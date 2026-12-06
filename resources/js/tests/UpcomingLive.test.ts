import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import Upcoming from '../components/Upcoming.vue';

const axiosGet = vi.hoisted(() => vi.fn());
const echo = vi.hoisted(() => ({
    handlers: {} as Record<string, (payload: unknown) => void>,
    reconnect: null as null | (() => void),
}));

vi.mock('axios', () => ({
    default: {request: vi.fn(), get: axiosGet, isAxiosError: () => false},
}));
vi.mock('@ts-pro/vue-eternal-loading', () => ({
    VueEternalLoading: {props: ['load'], template: '<div data-test="loader"></div>'},
}));
vi.mock('@inertiajs/vue3', () => ({usePage: () => ({props: {flash: {}, auth: {user: {id: 7}}}})}));
vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: (callback: () => void) => {
            echo.reconnect = callback;
        },
        privateChannel: () => ({
            listen: (event: string, callback: (payload: unknown) => void) => {
                echo.handlers[event] = callback;
            },
        }),
    }),
}));

const song = (id: number, extra: Record<string, unknown> = {}) => ({
    id,
    name: `Song ${id}`,
    artists: [{name: 'A'}],
    album: {name: 'Al', image_url: ''},
    length: 1000,
    score: 0,
    vote: 0,
    user: 'u',
    user_id: 9,
    css_classes: '',
    fallback_name: null,
    created_at: `2030-01-01T00:00:${String(id).padStart(2, '0')}Z`,
    ...extra,
});

const songs = (count: number) => Array.from({length: count}, (_, index) => song(index + 1));
const mountQueue = (initialState: ReturnType<typeof songs>) => mount(Upcoming, {props: {party: 'ABC', initialState}});
const names = (wrapper: ReturnType<typeof mountQueue>) =>
    wrapper.findAll('[data-test="track-row"]').map((row) => row.text());
const order = (wrapper: ReturnType<typeof mountQueue>) =>
    names(wrapper).map((text) => Number(/Song (\d+)/.exec(text)?.[1]));
const fire = (event: string, payload: unknown) => echo.handlers[`UpcomingSong\\${event}`](payload);

describe('Upcoming live updates', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        echo.handlers = {};
        echo.reconnect = null;
    });
    afterEach(() => {
        vi.useRealTimers();
        axiosGet.mockReset();
    });

    it('moves a song to the broadcast position without refetching the queue', async () => {
        const wrapper = mountQueue(songs(5));

        fire('UpdatedEvent', song(4, {score: 9, position: 1, version: 10}));
        vi.advanceTimersByTime(5000);
        await flushPromises();

        expect(order(wrapper)).toEqual([4, 1, 2, 3, 5]);
        expect(axiosGet).not.toHaveBeenCalled();
    });

    it('keeps every loaded page when a song updates', async () => {
        const wrapper = mountQueue(songs(20));
        axiosGet.mockResolvedValue({data: {data: Array.from({length: 20}, (_, index) => song(21 + index))}});
        const loader = wrapper.getComponent('[data-test="loader"]') as unknown as {
            vm: {$props: {load: (action: unknown) => Promise<void>}};
        };
        await loader.vm.$props.load({loaded: vi.fn(), error: vi.fn()});
        await flushPromises();
        expect(order(wrapper)).toHaveLength(40);

        fire('UpdatedEvent', song(30, {score: 5, position: 2, version: 10}));
        await flushPromises();

        expect(order(wrapper)).toHaveLength(40);
        expect(order(wrapper).slice(0, 3)).toEqual([1, 30, 2]);
    });

    it('ignores an update older than the last one applied for that song', async () => {
        const wrapper = mountQueue(songs(3));

        fire('UpdatedEvent', song(3, {position: 1, version: 20}));
        fire('UpdatedEvent', song(3, {position: 3, version: 10}));
        await flushPromises();

        expect(order(wrapper)).toEqual([3, 1, 2]);
    });

    it('does not bring a removed song back with an older update', async () => {
        const wrapper = mountQueue(songs(3));

        fire('RemovedEvent', {id: 2, played: false, version: 20});
        fire('UpdatedEvent', song(2, {position: 1, version: 10}));
        await flushPromises();

        expect(order(wrapper)).toEqual([1, 3]);
    });

    it('keeps the viewer vote when a shared update arrives', async () => {
        const wrapper = mountQueue([song(1, {vote: 1}), song(2)]);

        fire('UpdatedEvent', song(1, {score: 3, vote: null, position: 1, version: 5}));
        await flushPromises();

        expect(wrapper.find('[data-test="track-row"]').html()).toContain('3');
        expect(wrapper.find('[aria-pressed="true"]').exists()).toBe(true);
    });

    const loadMore = async (wrapper: ReturnType<typeof mountQueue>) => {
        const loader = wrapper.getComponent('[data-test="loader"]') as unknown as {
            vm: {$props: {load: (action: unknown) => Promise<void>}};
        };
        const action = {loaded: vi.fn(), error: vi.fn()};
        await loader.vm.$props.load(action);
        return action;
    };

    it('resyncs with a single request sized to the loaded rows', async () => {
        const wrapper = mountQueue(songs(20));
        axiosGet.mockResolvedValueOnce({data: {data: [song(21)]}});
        await loadMore(wrapper);
        axiosGet.mockClear();
        axiosGet.mockResolvedValue({data: {data: songs(3)}});

        echo.reconnect?.();
        await flushPromises();

        expect(axiosGet.mock.calls.map((call) => call[1])).toEqual([{params: {page: 1, per_page: 50}}]);
        expect(order(wrapper)).toEqual([1, 2, 3]);
    });

    it('resyncs up to 200 loaded rows in one call and keeps the loader mounted', async () => {
        const wrapper = mountQueue(songs(20));
        for (let index = 0; index < 4; index++) {
            axiosGet.mockResolvedValueOnce({
                data: {data: Array.from({length: 50}, (_, i) => song(1 + index * 50 + i))},
            });
            await loadMore(wrapper);
        }
        expect(order(wrapper)).toHaveLength(200);
        const loaderBefore = wrapper.find('[data-test="loader"]').element;
        axiosGet.mockClear();
        axiosGet.mockResolvedValueOnce({data: {data: songs(200).reverse()}});

        echo.reconnect?.();
        await flushPromises();

        expect(axiosGet.mock.calls.map((call) => call[1])).toEqual([{params: {page: 1, per_page: 200}}]);
        expect(order(wrapper)).toHaveLength(200);
        expect(order(wrapper)[0]).toBe(200);
        expect(wrapper.find('[data-test="loader"]').element).toBe(loaderBefore);
    });

    it('caps the resync at 200 rows and resumes lazily from the next offset', async () => {
        const wrapper = mountQueue(songs(20));
        for (let index = 0; index < 5; index++) {
            axiosGet.mockResolvedValueOnce({
                data: {data: Array.from({length: 50}, (_, i) => song(1 + index * 50 + i))},
            });
            await loadMore(wrapper);
        }
        expect(order(wrapper)).toHaveLength(250);
        axiosGet.mockClear();
        axiosGet.mockResolvedValueOnce({data: {data: songs(200)}});

        echo.reconnect?.();
        await flushPromises();
        expect(axiosGet.mock.calls.map((call) => call[1])).toEqual([{params: {page: 1, per_page: 200}}]);

        axiosGet.mockResolvedValueOnce({data: {data: []}});
        await loadMore(wrapper);
        expect(axiosGet.mock.calls[1][1]).toEqual({params: {page: 5, per_page: 50}});
    });

    it('marks the list complete when the resync returns fewer rows than requested', async () => {
        const wrapper = mountQueue(songs(20));
        axiosGet.mockResolvedValue({data: {data: songs(5)}});

        echo.reconnect?.();
        await flushPromises();

        expect(wrapper.find('[data-test="loader"]').exists()).toBe(false);
    });

    it('shares one request between concurrent loads of the same page', async () => {
        const wrapper = mountQueue(songs(20));
        let release: (value: unknown) => void = () => undefined;
        axiosGet.mockReturnValueOnce(new Promise((resolve) => (release = resolve)));

        const first = loadMore(wrapper);
        const second = loadMore(wrapper);
        release({data: {data: [song(21)]}});
        const [a, b] = await Promise.all([first, second]);

        expect(axiosGet).toHaveBeenCalledTimes(1);
        expect(a.loaded).toHaveBeenCalledWith(1, 50);
        expect(b.loaded).toHaveBeenCalledWith(1, 50);
        expect(order(wrapper)).toHaveLength(21);
    });

    it('discards a scroll load that resolves after a resync', async () => {
        const wrapper = mountQueue(songs(20));
        let release: (value: unknown) => void = () => undefined;
        axiosGet.mockReturnValueOnce(new Promise((resolve) => (release = resolve)));
        const pending = loadMore(wrapper);
        axiosGet.mockResolvedValueOnce({data: {data: songs(20)}});

        echo.reconnect?.();
        await flushPromises();
        release({data: {data: [song(99)]}});
        await pending;

        expect(order(wrapper)).not.toContain(99);
    });

    it('applies only the newest of overlapping refetches', async () => {
        const wrapper = mountQueue(songs(2));
        let releaseFirst: (value: unknown) => void = () => undefined;
        axiosGet.mockReturnValueOnce(new Promise((resolve) => (releaseFirst = resolve)));
        axiosGet.mockResolvedValueOnce({data: {data: [song(8)]}});

        echo.reconnect?.();
        echo.reconnect?.();
        await flushPromises();
        releaseFirst({data: {data: [song(9)]}});
        await flushPromises();

        expect(order(wrapper)).toEqual([8]);
    });
});
