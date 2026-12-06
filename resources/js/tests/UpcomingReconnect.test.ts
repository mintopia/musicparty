import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import Upcoming from '../components/Upcoming.vue';
import {setEchoFactory} from '@/composables/useEcho';

const axiosGet = vi.hoisted(() => vi.fn());

vi.mock('axios', () => ({
    default: {request: vi.fn(), get: axiosGet, isAxiosError: () => false},
}));
vi.mock('@ts-pro/vue-eternal-loading', () => ({
    VueEternalLoading: {props: ['load'], template: '<div data-test="loader"></div>'},
}));
vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        props: {flash: {}, auth: {user: {id: 7}}, reverb: {appKey: 'k', host: 'h', port: 443, forceTLS: true}},
    }),
}));

type StateHandler = (states: {previous: string; current: string}) => void;

function echoWithHandlers(): StateHandler[] {
    const handlers: StateHandler[] = [];
    setEchoFactory(() => ({
        private: () => ({listen: () => undefined}),
        channel: () => ({listen: () => undefined}),
        leave: () => undefined,
        connector: {
            pusher: {
                connection: {bind: (_e: string, cb: StateHandler) => handlers.push(cb), unbind: () => undefined},
            },
        },
    }));

    return handlers;
}

async function reconnect(handlers: StateHandler[]): Promise<void> {
    handlers.forEach((h) => h({previous: 'connected', current: 'unavailable'}));
    handlers.forEach((h) => h({previous: 'unavailable', current: 'connected'}));
    await vi.advanceTimersByTimeAsync(10000);
}

describe('Upcoming reconnect', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => {
        setEchoFactory(null);
        vi.useRealTimers();
        vi.restoreAllMocks();
        axiosGet.mockReset();
    });

    it('waits out the jitter, then checks the version and refetches page 1 once when it differs', async () => {
        vi.spyOn(Math, 'random').mockReturnValue(0.5);
        const handlers = echoWithHandlers();
        axiosGet.mockImplementation((url: string) =>
            Promise.resolve({data: url.endsWith('/version') ? {queue_version: 'b'} : {data: [], queue_version: 'b'}}),
        );
        mount(Upcoming, {props: {party: 'ABC', initialState: [], queueVersion: 'a'}});

        handlers.forEach((h) => h({previous: 'connected', current: 'unavailable'}));
        handlers.forEach((h) => h({previous: 'unavailable', current: 'connected'}));
        vi.advanceTimersByTime(4999);
        await flushPromises();
        expect(axiosGet).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1);
        await flushPromises();
        expect(axiosGet).toHaveBeenCalledTimes(2);
        expect(axiosGet.mock.calls[0][0]).toMatch(/\/version$/);
        expect(axiosGet.mock.calls[1][1]).toEqual({params: {page: 1, per_page: 50}});
    });

    it('skips the list call when the server version matches', async () => {
        const handlers = echoWithHandlers();
        axiosGet.mockResolvedValue({data: {queue_version: 'a'}});
        mount(Upcoming, {props: {party: 'ABC', initialState: [], queueVersion: 'a'}});

        await reconnect(handlers);
        await flushPromises();

        expect(axiosGet).toHaveBeenCalledTimes(1);
        expect(axiosGet.mock.calls[0][0]).toMatch(/\/version$/);
    });

    it('resyncs when the version check fails', async () => {
        const handlers = echoWithHandlers();
        axiosGet.mockImplementation((url: string) =>
            url.endsWith('/version')
                ? Promise.reject(new Error('offline'))
                : Promise.resolve({data: {data: [], queue_version: 'a'}}),
        );
        mount(Upcoming, {props: {party: 'ABC', initialState: [], queueVersion: 'a'}});

        await reconnect(handlers);
        await flushPromises();

        expect(axiosGet).toHaveBeenCalledTimes(2);
    });

    it('adopts the version from a resync so the next unchanged reconnect skips', async () => {
        const handlers = echoWithHandlers();
        axiosGet.mockImplementation((url: string) =>
            Promise.resolve({data: url.endsWith('/version') ? {queue_version: 'b'} : {data: [], queue_version: 'b'}}),
        );
        mount(Upcoming, {props: {party: 'ABC', initialState: [], queueVersion: 'a'}});

        await reconnect(handlers);
        await flushPromises();
        expect(axiosGet).toHaveBeenCalledTimes(2);

        await reconnect(handlers);
        await flushPromises();
        expect(axiosGet).toHaveBeenCalledTimes(3);
    });
});
