import axios, {AxiosError} from 'axios';
import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, describe, expect, it, vi} from 'vitest';
import PlayerUnit from '@/components/Dashboard/PlayerUnit.vue';
import ResumeOnDevice from '@/components/Dashboard/ResumeOnDevice.vue';
import type {DashboardDevice} from '@/types';

vi.mock('@inertiajs/vue3', () => ({router: {reload: vi.fn()}}));
const device = (id: string, overrides: Partial<DashboardDevice> = {}): DashboardDevice => ({
    id,
    name: `Speaker ${id}`,
    type: 'Speaker',
    isActive: false,
    isRestricted: false,
    label: 'Speaker',
    icon: 'ti-speakerphone',
    ...overrides,
});

const mountResume = (devices: DashboardDevice[], selectedDeviceId: string | null = null) =>
    mount(ResumeOnDevice, {props: {code: 'ABC', host: 'host', devices, selectedDeviceId}});

describe('ResumeOnDevice', () => {
    afterEach(() => vi.restoreAllMocks());

    it('starts the paused track on the chosen device', async () => {
        const request = vi.spyOn(axios, 'request').mockResolvedValue({data: {}});
        const wrapper = mountResume([device('a'), device('b')], 'a');

        await wrapper.get('[data-test="resume-toggle"]').trigger('click');
        await wrapper.get('[data-test="device-b"]').setValue(true);
        await wrapper.get('[data-test="resume-here"]').trigger('click');
        await flushPromises();

        expect(request).toHaveBeenCalledWith(expect.objectContaining({data: {deviceId: 'b', mode: 'start'}}));
    });

    it('does not allow restricted devices', async () => {
        const wrapper = mountResume([device('a', {isRestricted: true})], 'a');

        await wrapper.get('[data-test="resume-toggle"]').trigger('click');

        expect(wrapper.get('[data-test="device-a"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-test="resume-here"]').attributes('disabled')).toBeDefined();
    });

    it('shows the failure inline', async () => {
        vi.spyOn(axios, 'request').mockImplementation(
            (config) =>
                Promise.reject(
                    new AxiosError('failed', 'ERR_BAD_RESPONSE', config as never, null, {
                        status: 409,
                        data: {code: 'device_restricted', message: 'That device cannot be controlled.'},
                        statusText: '',
                        headers: {},
                        config,
                    } as never),
                ) as never,
        );
        const wrapper = mountResume([device('a')], 'a');

        await wrapper.get('[data-test="resume-toggle"]').trigger('click');
        await wrapper.get('[data-test="resume-here"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="resume-error"]').text()).toBe('That device cannot be controlled.');
    });
});

describe('PlayerUnit resume control', () => {
    const mountUnit = (kind: string, canStart: boolean) =>
        mount(PlayerUnit, {
            props: {
                code: 'ABC',
                host: 'host',
                state: {now: null, status: null, current: null} as never,
                control: {start: {devices: [device('a')], selectedDeviceId: 'a'}, health: {}} as never,
                status: {kind, tone: 'paused', headline: '', detail: ''} as never,
                webPlayerUrl: null,
                relinkUrl: null,
                canControl: true,
                canStart,
            },
            global: {stubs: {HealthGrid: true, SeekBar: true, RateControl: true}},
        });

    it('is offered only while paused and only to people who can start playback', () => {
        expect(mountUnit('paused', true).find('[data-test="resume-on-device"]').exists()).toBe(true);
        expect(mountUnit('playing', true).find('[data-test="resume-on-device"]').exists()).toBe(false);
        expect(mountUnit('paused', false).find('[data-test="resume-on-device"]').exists()).toBe(false);
    });
});
