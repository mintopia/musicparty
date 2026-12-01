import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import RollingNumber from '@/components/RollingNumber.vue';
import Upcoming from '@/components/Upcoming.vue';
import {createCoalescer} from '@/lib/coalesce';
import {setHandoffActive} from '@/lib/motionGate';
import {motionEnabled, springSamples, MOVE_SPRING} from '@/lib/springFlip';

const echo = vi.hoisted(() => ({handlers: {} as Record<string, (payload: unknown) => void>}));

vi.mock('axios', () => ({default: {request: vi.fn(), get: vi.fn(), isAxiosError: () => false}}));
vi.mock('@ts-pro/vue-eternal-loading', () => ({
    VueEternalLoading: {props: ['load'], template: '<div></div>'},
}));
vi.mock('@inertiajs/vue3', () => ({usePage: () => ({props: {flash: {}, auth: {user: {id: 7}}}})}));
vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: () => undefined,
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

function stubMotion(reduced = false): ReturnType<typeof vi.fn> {
    const animate = vi.fn(() => ({finished: Promise.resolve(), cancel: vi.fn(), id: ''}));
    vi.stubGlobal('matchMedia', () => ({matches: reduced}));
    Object.defineProperty(Element.prototype, 'animate', {value: animate, configurable: true, writable: true});
    Object.defineProperty(Element.prototype, 'getAnimations', {value: () => [], configurable: true, writable: true});

    return animate;
}

function clearMotion(): void {
    vi.unstubAllGlobals();
    Reflect.deleteProperty(Element.prototype, 'animate');
    Reflect.deleteProperty(Element.prototype, 'getAnimations');
}

describe('createCoalescer', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('flushes once after a quiet window however many touches arrive', () => {
        const flush = vi.fn();
        const coalescer = createCoalescer(flush, 150, 420);
        coalescer.touch();
        vi.advanceTimersByTime(100);
        coalescer.touch();
        vi.advanceTimersByTime(100);
        expect(flush).not.toHaveBeenCalled();
        vi.advanceTimersByTime(60);
        expect(flush).toHaveBeenCalledTimes(1);
    });

    it('never waits past the ceiling during a continuous burst', () => {
        const flush = vi.fn();
        const coalescer = createCoalescer(flush, 150, 420);
        for (let elapsed = 0; elapsed < 420; elapsed += 100) {
            coalescer.touch();
            vi.advanceTimersByTime(100);
        }
        vi.advanceTimersByTime(20);
        expect(flush).toHaveBeenCalledTimes(1);
    });
});

describe('springSamples', () => {
    it('starts at rest, settles on exactly 1 and overshoots only slightly', () => {
        const samples = springSamples(MOVE_SPRING);
        expect(samples[0]).toBeCloseTo(0);
        expect(samples.at(-1)).toBe(1);
        expect(Math.max(...samples)).toBeLessThan(1.08);
    });
});

describe('motion gating', () => {
    afterEach(() => {
        clearMotion();
        setHandoffActive(false);
    });

    it('is off without the Web Animations API, under reduced motion and during a hand-off', () => {
        expect(motionEnabled()).toBe(false);
        stubMotion();
        expect(motionEnabled()).toBe(true);
        setHandoffActive(true);
        expect(motionEnabled()).toBe(false);
        setHandoffActive(false);
        clearMotion();
        stubMotion(true);
        expect(motionEnabled()).toBe(false);
    });
});

describe('RollingNumber', () => {
    afterEach(clearMotion);

    it('renders plain text when motion is unavailable', async () => {
        const wrapper = mount(RollingNumber, {props: {value: 3}});
        await wrapper.setProps({value: 4});

        expect(wrapper.text()).toBe('4');
        expect(wrapper.find('.odo').exists()).toBe(false);
    });

    it('rolls only the digits that change and keeps the real value for readers', async () => {
        const animate = stubMotion();
        const wrapper = mount(RollingNumber, {props: {value: 19}});
        await wrapper.setProps({value: 20});

        expect(wrapper.get('.odo-sr').text()).toBe('20');
        expect(wrapper.element.textContent).toBe('20');
        expect(animate).toHaveBeenCalledTimes(2);
        const columns = wrapper.findAll<HTMLElement>('.odo-col');
        expect(columns.map((column) => Number(column.element.dataset.idx) % 10)).toEqual([2, 0]);
    });

    it('swaps instantly during a hand-off', async () => {
        const animate = stubMotion();
        const wrapper = mount(RollingNumber, {props: {value: 5}});
        setHandoffActive(true);
        await wrapper.setProps({value: 6});
        setHandoffActive(false);

        expect(animate).not.toHaveBeenCalled();
        expect(Number(wrapper.get<HTMLElement>('.odo-col').element.dataset.idx) % 10).toBe(6);
    });
});

describe('Upcoming reorder motion', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        echo.handlers = {};
    });
    afterEach(() => {
        vi.useRealTimers();
        clearMotion();
        setHandoffActive(false);
    });

    const mountQueue = () =>
        mount(Upcoming, {props: {party: 'ABC', initialState: [song(1), song(2), song(3)]}, attachTo: document.body});
    const order = (wrapper: ReturnType<typeof mountQueue>) =>
        wrapper.findAll('[data-test="track-row"]').map((row) => row.attributes('data-flip-key'));
    const fire = (event: string, payload: unknown) => echo.handlers[`UpcomingSong\\${event}`](payload);

    it('holds a burst of updates and applies them as one reorder', async () => {
        stubMotion();
        const wrapper = mountQueue();

        fire('UpdatedEvent', song(3, {score: 5, position: 2, version: 1}));
        fire('UpdatedEvent', song(3, {score: 6, position: 1, version: 2}));
        await flushPromises();
        expect(order(wrapper)).toEqual(['1', '2', '3']);

        vi.advanceTimersByTime(160);
        await flushPromises();
        expect(order(wrapper)).toEqual(['3', '1', '2']);
        wrapper.unmount();
    });

    it('applies updates immediately when motion is off', async () => {
        const wrapper = mountQueue();
        fire('UpdatedEvent', song(3, {score: 6, position: 1, version: 2}));
        await flushPromises();

        expect(order(wrapper)).toEqual(['3', '1', '2']);
        wrapper.unmount();
    });

    it('releases held updates the moment a hand-off starts', async () => {
        stubMotion();
        const wrapper = mountQueue();
        fire('UpdatedEvent', song(3, {score: 6, position: 1, version: 2}));
        setHandoffActive(true);
        await flushPromises();

        expect(order(wrapper)).toEqual(['3', '1', '2']);
        wrapper.unmount();
    });
});
