import axios, {AxiosError} from 'axios';
import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {router} from '@inertiajs/vue3';
import ControlRoom from '@/components/Dashboard/ControlRoom.vue';
import {notifyKey} from '@/lib/dashboard';

vi.mock('@inertiajs/vue3', () => ({router: {reload: vi.fn()}}));

const mountRoom = (canControl: boolean, notify: (message: string) => void = () => undefined) =>
    mount(ControlRoom, {
        props: {
            code: 'ABC',
            partyName: 'Party',
            host: 'example.test',
            state: {now: null} as never,
            control: {
                start: {state: 'ready'},
                playingFrom: {label: ''},
                health: {player: {connected: true}, link: 'connected', polling: 'on'},
            } as never,
            status: {kind: 'playing', tone: 'playing', headline: 'Playing', age: {words: 'just now'}} as never,
            links: {} as never,
            upNext: [],
            total: 0,
            queueUrl: '/queue',
            canControl,
            canModerate: true,
        },
        global: {
            stubs: {PlayerUnit: true, UpNextDeck: true, StartPlaybackPanel: true},
            provide: {[notifyKey as symbol]: notify},
        },
    });

describe('ControlRoom check Spotify now', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('is offered only to people who can control playback', () => {
        expect(mountRoom(true).find('[data-test="status-refresh"]').exists()).toBe(true);
        expect(mountRoom(false).find('[data-test="status-refresh"]').exists()).toBe(false);
    });

    it('is labelled for assistive tech', () => {
        const button = mountRoom(true).get('[data-test="status-refresh"]');

        expect(button.attributes('aria-label')).toBe('Check Spotify now');
        expect(button.attributes('title')).toBe('Check Spotify now');
    });

    it('queues a poll, spins and announces Checking, then reloads the control props and settles', async () => {
        const request = vi.spyOn(axios, 'request').mockResolvedValue({data: {status: 'queued'}});
        const wrapper = mountRoom(true);

        await wrapper.get('[data-test="status-refresh"]').trigger('click');
        await flushPromises();

        expect(request).toHaveBeenCalledWith(
            expect.objectContaining({method: 'post', url: expect.stringContaining('/playback/refresh')}),
        );
        expect(wrapper.get('[data-test="status-refresh"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-test="status-refresh"] .ti').classes()).toContain('is-spinning');
        expect(wrapper.get('[data-test="status-checking"]').text()).toBe('Checking…');

        await vi.advanceTimersByTimeAsync(2000);
        expect(router.reload).toHaveBeenCalledWith({only: ['control']});

        await vi.advanceTimersByTimeAsync(2000);
        expect(wrapper.get('[data-test="status-refresh"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.find('[data-test="status-checking"]').exists()).toBe(false);
    });

    it('reports a failure through the toast and re-enables the button', async () => {
        const notify = vi.fn();
        vi.spyOn(axios, 'request').mockImplementation(
            (config) =>
                Promise.reject(
                    new AxiosError('failed', 'ERR_BAD_RESPONSE', config as never, null, {
                        status: 409,
                        data: {code: 'relink_required', message: 'The Spotify link has expired and must be re-linked.'},
                        statusText: '',
                        headers: {},
                        config,
                    } as never),
                ) as never,
        );
        const wrapper = mountRoom(true, notify);

        await wrapper.get('[data-test="status-refresh"]').trigger('click');
        await flushPromises();

        expect(notify).toHaveBeenCalledWith('The Spotify link has expired and must be re-linked.');
        expect(wrapper.get('[data-test="status-refresh"]').attributes('disabled')).toBeUndefined();
    });
});
