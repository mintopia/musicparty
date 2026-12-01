import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';

type Handoff = typeof import('@/lib/trackHandoff');

let handoff: Handoff;
let startViewTransition: ReturnType<typeof vi.fn>;
let finish: () => void;
let reduced: boolean;

beforeEach(async () => {
    vi.useFakeTimers();
    vi.resetModules();
    reduced = false;
    vi.stubGlobal(
        'matchMedia',
        vi.fn(() => ({matches: reduced})),
    );
    startViewTransition = vi.fn((update: () => Promise<void>) => {
        const finished = new Promise<void>((resolve) => {
            finish = resolve;
        });
        void update();

        return {finished};
    });
    (document as unknown as {startViewTransition: unknown}).startViewTransition = startViewTransition;
    handoff = await import('@/lib/trackHandoff');
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    delete (document as unknown as {startViewTransition?: unknown}).startViewTransition;
});

describe('submitHandoff', () => {
    it('joins a stage advance and a queue removal inside one transition, in arrival order', async () => {
        const order: string[] = [];
        handoff.submitHandoff('stage', () => order.push('stage'), {movesUpNextToNowPlaying: true});
        expect(order).toEqual([]);
        handoff.submitHandoff('queue', () => order.push('queue'));

        expect(startViewTransition).toHaveBeenCalledTimes(1);
        await vi.advanceTimersByTimeAsync(0);
        expect(order).toEqual(['stage', 'queue']);
        expect(handoff.handoffRunning.value).toBe(true);
        finish();
        await vi.advanceTimersByTimeAsync(0);
        expect(handoff.handoffRunning.value).toBe(false);
    });

    it('works when the queue event arrives first', async () => {
        const order: string[] = [];
        handoff.submitHandoff('queue', () => order.push('queue'));
        handoff.submitHandoff('stage', () => order.push('stage'), {movesUpNextToNowPlaying: true});

        await vi.advanceTimersByTimeAsync(0);
        expect(startViewTransition).toHaveBeenCalledTimes(1);
        expect(order).toEqual(['queue', 'stage']);
    });

    it('commits a lone stage advance after the window when no partner arrives', async () => {
        const apply = vi.fn();
        handoff.submitHandoff('stage', apply, {movesUpNextToNowPlaying: true});
        await vi.advanceTimersByTimeAsync(199);
        expect(apply).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(1);

        expect(startViewTransition).toHaveBeenCalledTimes(1);
        expect(apply).toHaveBeenCalledTimes(1);
    });

    it('commits a lone queue removal on the page with no stage', async () => {
        const apply = vi.fn();
        handoff.submitHandoff('queue', apply);
        await vi.advanceTimersByTimeAsync(200);

        expect(startViewTransition).toHaveBeenCalledTimes(1);
        expect(apply).toHaveBeenCalledTimes(1);
    });

    it('applies a stage change that is neither an advance nor paired without a transition', async () => {
        const apply = vi.fn();
        handoff.submitHandoff('stage', apply, {animate: true});
        await vi.advanceTimersByTimeAsync(200);

        expect(startViewTransition).not.toHaveBeenCalled();
        expect(apply).toHaveBeenCalledTimes(1);
    });

    it('applies non-animated work immediately, but behind anything already held back', () => {
        const order: string[] = [];
        handoff.submitHandoff('stage', () => order.push('plain'), {animate: false});
        expect(order).toEqual(['plain']);

        handoff.submitHandoff('stage', () => order.push('first'), {movesUpNextToNowPlaying: true});
        handoff.submitHandoff('stage', () => order.push('second'), {animate: false});
        expect(order).toEqual(['plain']);
        handoff.flushHandoff();
        expect(order).toEqual(['plain', 'first', 'second']);
        expect(startViewTransition).not.toHaveBeenCalled();
    });

    it('flushHandoff applies pending work at once and cancels the window', async () => {
        const apply = vi.fn();
        handoff.submitHandoff('queue', apply);
        handoff.flushHandoff();
        await vi.advanceTimersByTimeAsync(500);

        expect(apply).toHaveBeenCalledTimes(1);
        expect(startViewTransition).not.toHaveBeenCalled();
    });

    it('swaps instantly under reduced motion', () => {
        reduced = true;
        const apply = vi.fn();
        handoff.submitHandoff('stage', apply, {movesUpNextToNowPlaying: true});

        expect(apply).toHaveBeenCalledTimes(1);
        expect(startViewTransition).not.toHaveBeenCalled();
    });

    it('swaps instantly without startViewTransition', () => {
        delete (document as unknown as {startViewTransition?: unknown}).startViewTransition;
        const apply = vi.fn();
        handoff.submitHandoff('queue', apply);

        expect(apply).toHaveBeenCalledTimes(1);
    });

    it('does not start a second transition while one is running', async () => {
        handoff.submitHandoff('stage', vi.fn(), {movesUpNextToNowPlaying: true});
        handoff.submitHandoff('queue', vi.fn());
        await vi.advanceTimersByTimeAsync(0);
        const apply = vi.fn();
        handoff.submitHandoff('stage', apply, {movesUpNextToNowPlaying: true});

        expect(startViewTransition).toHaveBeenCalledTimes(1);
        expect(apply).toHaveBeenCalledTimes(1);
    });

    it('names the head row and Up Next art for the morph, then clears every name', async () => {
        document.body.innerHTML = `
            <img data-handoff="next-art"><span data-handoff="next-meta"></span>
            <div data-handoff="queue-row" data-song-id="1"><img data-handoff="queue-art"><div data-handoff="queue-title"></div></div>
            <div data-handoff="queue-row" data-song-id="2"></div>`;
        handoff.submitHandoff('queue', vi.fn());
        await vi.advanceTimersByTimeAsync(200);

        const named = (selector: string): string =>
            document.querySelector<HTMLElement>(selector)?.style.viewTransitionName ?? '';
        expect(named('[data-handoff="queue-art"]')).toBe('');
        expect(named('[data-handoff="next-art"]')).toBe('sa');
        expect(named('[data-handoff="queue-row"][data-song-id="2"]')).toBe('qr-2');

        finish();
        await vi.advanceTimersByTimeAsync(0);
        const leftover = Array.from(document.querySelectorAll<HTMLElement>('[data-handoff]')).filter(
            (element) => element.style.viewTransitionName !== '',
        );
        expect(leftover).toEqual([]);
    });
});

describe('trackKey', () => {
    it('prefers the provider id and tolerates missing tracks', () => {
        expect(handoff.trackKey(null)).toBeNull();
        expect(handoff.trackKey({provider_track_id: 'abc', name: 'A', length: 1} as never)).toBe('abc');
        expect(handoff.trackKey({name: 'A', length: 1} as never)).toBe('A|1');
    });
});
