import axios, {AxiosError} from 'axios';
import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, describe, expect, it, vi} from 'vitest';
import {router} from '@inertiajs/vue3';
import DeviceMenu from '@/components/Dashboard/DeviceMenu.vue';
import PlayerUnit from '@/components/Dashboard/PlayerUnit.vue';
import type {DashboardDevice} from '@/types';

vi.mock('@inertiajs/vue3', () => ({router: {reload: vi.fn()}}));

const device = (id: string, overrides: Partial<DashboardDevice> = {}): DashboardDevice => ({
    id,
    name: `Device ${id}`,
    type: 'Speaker',
    isActive: false,
    isRestricted: false,
    label: 'Speaker',
    icon: 'ti-device-speaker',
    ...overrides,
});

const devices = [
    device('web', {icon: 'ti-device-laptop', name: 'Music Party ABC'}),
    device('a'),
    device('b', {isRestricted: true}),
];

const mountMenu = (props: Record<string, unknown> = {}) =>
    mount(DeviceMenu, {
        attachTo: document.body,
        props: {
            code: 'ABC',
            device: {id: 'web', name: 'Music Party ABC'},
            playerLabel: 'Web Player',
            playing: false,
            devices,
            interactive: true,
            ...props,
        },
    });

function failWith(status: number, code: string, message: string) {
    return vi.spyOn(axios, 'request').mockImplementation(
        (config) =>
            Promise.reject(
                new AxiosError('failed', 'ERR_BAD_RESPONSE', config as never, null, {
                    status,
                    data: {code, message},
                    statusText: '',
                    headers: {},
                    config,
                } as never),
            ) as never,
    );
}

async function openMenu(wrapper: ReturnType<typeof mountMenu>): Promise<void> {
    await wrapper.get('[data-test="device-chip"]').trigger('click');
    await flushPromises();
}

describe('DeviceMenu', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('shows the current device and how the party hears from it', () => {
        const wrapper = mountMenu();

        expect(wrapper.get('[data-test="device-name"]').text()).toBe('Music Party ABC');
        expect(wrapper.get('[data-test="device-sub"]').text()).toBe('Paused · Speaker');
        wrapper.unmount();
    });

    it('says the device type, never the playback source, while playing', () => {
        const wrapper = mountMenu({
            playing: true,
            playerLabel: 'Polling',
            device: {id: 'pc', name: 'Desk'},
            devices: [device('pc', {name: 'Desk', type: 'Computer'})],
        });

        expect(wrapper.get('[data-test="device-sub"]').text()).toBe('Playing · Computer');
        expect(wrapper.text()).not.toContain('Polling');
        wrapper.unmount();
    });

    it('is static text when the viewer cannot start playback', () => {
        const wrapper = mountMenu({interactive: false});

        expect(wrapper.find('[data-test="device-chip"]').exists()).toBe(false);
        expect(wrapper.get('[data-test="device-chip-static"]').text()).toContain('Music Party ABC');
        wrapper.unmount();
    });

    it('opens an accessible menu listing the other devices, restricted ones disabled', async () => {
        vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu();
        const chip = wrapper.get('[data-test="device-chip"]');

        expect(chip.attributes('aria-haspopup')).toBe('menu');
        expect(chip.attributes('aria-expanded')).toBe('false');
        await openMenu(wrapper);

        expect(chip.attributes('aria-expanded')).toBe('true');
        expect(wrapper.get('[data-test="device-menu"]').attributes('role')).toBe('menu');
        expect(wrapper.get('[data-test="device-current"]').text()).toContain('Current device');
        expect(wrapper.find('[data-test="device-option-web"]').exists()).toBe(false);
        expect(wrapper.get('[data-test="device-option-a"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-test="device-option-b"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-test="device-option-b"]').text()).toContain(`Can't be controlled remotely`);
        expect(wrapper.get('[data-test="device-hint"]').text()).toBe(
            'The party moves to the device you pick. Press play to start it there.',
        );
        wrapper.unmount();
    });

    it('uses the playing hint while playing', async () => {
        vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu({playing: true});

        await openMenu(wrapper);

        expect(wrapper.get('[data-test="device-hint"]').text()).toBe('Playback moves to the device you pick.');
        wrapper.unmount();
    });

    it('moves focus into the menu, closes on Escape and returns focus to the button', async () => {
        vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu();
        const chip = wrapper.get('[data-test="device-chip"]');

        await openMenu(wrapper);
        expect(wrapper.get('[data-test="device-menu"]').element.contains(document.activeElement)).toBe(true);

        await wrapper.get('[data-test="device-menu"]').trigger('keydown', {key: 'Escape'});
        await flushPromises();

        expect(wrapper.find('[data-test="device-menu"]').exists()).toBe(false);
        expect(document.activeElement).toBe(chip.element);
        wrapper.unmount();
    });

    it('moves between devices with the arrow keys', async () => {
        vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu();

        await openMenu(wrapper);
        const items = wrapper.get('[data-test="device-menu"]').findAll('[role="menuitem"]:not([disabled])');
        (items[0].element as HTMLElement).focus();
        await wrapper.get('[data-test="device-menu"]').trigger('keydown', {key: 'ArrowDown'});

        expect(document.activeElement).toBe(items[1].element);
        wrapper.unmount();
    });

    it('closes when clicking outside', async () => {
        vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu();

        await openMenu(wrapper);
        document.body.click();
        await flushPromises();

        expect(wrapper.find('[data-test="device-menu"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('transfers playback to the picked device and reloads the dashboard', async () => {
        const request = vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu();

        await openMenu(wrapper);
        await wrapper.get('[data-test="device-option-a"]').trigger('click');
        await flushPromises();

        expect(request).toHaveBeenLastCalledWith(
            expect.objectContaining({
                method: 'post',
                url: expect.stringContaining('/playback/transfer'),
                data: {deviceId: 'a'},
            }),
        );
        expect(router.reload).toHaveBeenCalled();
        expect(wrapper.find('[data-test="device-menu"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('shows a failed transfer inline and keeps the menu open', async () => {
        vi.spyOn(axios, 'request').mockResolvedValue({data: {data: devices}});
        const wrapper = mountMenu();
        await openMenu(wrapper);

        const request = failWith(
            422,
            'device_not_found',
            'That device is no longer available. Refresh the device list.',
        );
        await wrapper.get('[data-test="device-option-a"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="device-error"]').text()).toContain('no longer available');
        expect(wrapper.find('[data-test="device-menu"]').exists()).toBe(true);
        expect(request).toHaveBeenCalledTimes(3);
        wrapper.unmount();
    });
});

describe('PlayerUnit device menu', () => {
    const mountUnit = (canStart: boolean) =>
        mount(PlayerUnit, {
            props: {
                code: 'ABC',
                state: {
                    now: {name: 'Song', artists: [], album: null},
                    status: {isPlaying: false, progressMs: 0, length: 1000, sampledAt: new Date().toISOString()},
                    current: null,
                } as never,
                control: {
                    start: {devices, selectedDeviceId: 'web'},
                    health: {device: {id: 'web', name: 'Music Party ABC'}, player: {label: 'Web Player'}},
                    nowPlaying: {},
                    playingFrom: {},
                } as never,
                status: {kind: 'paused', tone: 'paused', headline: 'Paused', detail: ''} as never,
                canControl: true,
                canStart,
            },
            global: {stubs: {SeekBar: true, RateControl: true}},
        });

    it('is interactive only for people who can start playback', () => {
        expect(mountUnit(true).find('[data-test="device-chip"]').exists()).toBe(true);
        expect(mountUnit(false).find('[data-test="device-chip"]').exists()).toBe(false);
        expect(mountUnit(false).find('[data-test="device-chip-static"]').exists()).toBe(true);
    });

    it('drops the big headline while a track is shown', () => {
        expect(mountUnit(true).find('[data-test="status-headline"]').exists()).toBe(false);
    });
});
