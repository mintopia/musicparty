import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {ref} from 'vue';
import {useDashboardSync, type DashboardSyncTargets} from '@/composables/useDashboardSync';
import type {DashboardRequest, FlaggedRequest, LegacyPartyState} from '@/types';

const inertia = vi.hoisted(() => ({reload: vi.fn()}));
const echo = vi.hoisted(() => ({
    map: {} as Record<string, (payload: unknown) => void>,
    reconnect: null as null | (() => void),
    stopped: [] as string[],
    unmount: null as null | (() => void),
}));

vi.mock('@inertiajs/vue3', () => ({router: inertia}));
vi.mock('vue', async (original) => ({
    ...(await original<typeof import('vue')>()),
    onBeforeUnmount: (cb: () => void) => {
        echo.unmount = cb;
    },
}));
vi.mock('@/composables/useEcho', () => ({
    DASHBOARD_RECONNECT_JITTER_MS: 10000,
    useEcho: () => {
        const channel = {
            listen: (event: string, cb: (payload: unknown) => void) => {
                echo.map[event] = cb;
            },
            stopListening: (event: string) => {
                echo.stopped.push(event);
            },
        };

        return {
            onReconnect: (cb: () => void) => {
                echo.reconnect = cb;
            },
            trackConnection: () => ({value: true}),
            publicChannel: () => channel,
            privateChannel: () => channel,
        };
    },
}));

const UPDATED = 'UpcomingSong\\UpdatedEvent';
const REMOVED = 'UpcomingSong\\RemovedEvent';

function row(id: number, score: number, extra: Partial<DashboardRequest> = {}): DashboardRequest {
    return {
        id,
        name: `Song ${id}`,
        score,
        vote: 0,
        created_at: '2026-01-01T00:00:00Z',
        sent: false,
        ...extra,
    } as DashboardRequest;
}

function flagged(id: number): FlaggedRequest {
    return {id, reason: null, track: {name: `Flagged ${id}`}} as FlaggedRequest;
}

function state(currentId: number, isPlaying = true): LegacyPartyState {
    return {now: null, next: null, current: {id: currentId}, status: {isPlaying}} as unknown as LegacyPartyState;
}

let targets: DashboardSyncTargets;

function setup(items: DashboardRequest[], total = items.length, attentionFlagged: FlaggedRequest[] = []): void {
    targets = {
        state: ref(state(1)),
        upNext: ref(items.slice(0, 3)),
        upcoming: ref({items, total}),
        attention: ref({issues: [], flagged: attentionFlagged, flaggedTotal: attentionFlagged.length}),
    } as DashboardSyncTargets;
    useDashboardSync('ABC', targets);
}

const ids = (): number[] => targets.upcoming.value.items.map((item) => item.id);

describe('useDashboardSync', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.spyOn(Math, 'random').mockReturnValue(0.5);
        inertia.reload.mockReset();
        echo.stopped = [];
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('applies a queue update in place, reordering by position and keeping the viewer vote', () => {
        setup([row(1, 5, {vote: 1}), row(2, 3), row(3, 1)]);

        echo.map[UPDATED]({id: 3, name: 'Song 3', score: 9, vote: null, position: 1, version: 5, created_at: 'x'});
        vi.advanceTimersByTime(10000);

        expect(ids()).toEqual([3, 1, 2]);
        expect(targets.upNext.value.map((item) => item.id)).toEqual([3, 1, 2]);
        expect(targets.upcoming.value.total).toBe(3);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('keeps own vote when the broadcast row replaces an existing one', () => {
        setup([row(1, 5, {vote: 1}), row(2, 3)]);

        echo.map[UPDATED]({id: 1, name: 'Song 1', score: 6, vote: null, position: 1, version: 5, created_at: 'x'});

        expect(targets.upcoming.value.items[0]).toMatchObject({score: 6, vote: 1, sent: false});
    });

    it('counts a new request on a complete list', () => {
        setup([row(1, 5)]);

        echo.map[UPDATED]({id: 2, name: 'Song 2', score: 1, vote: null, position: 2, version: 5, created_at: 'x'});

        expect(ids()).toEqual([1, 2]);
        expect(targets.upcoming.value.total).toBe(2);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('ignores a stale update', () => {
        setup([row(1, 5)]);

        echo.map[UPDATED]({id: 1, name: 'Song 1', score: 8, vote: null, position: 1, version: 20, created_at: 'x'});
        echo.map[UPDATED]({id: 1, name: 'Song 1', score: 2, vote: null, position: 1, version: 10, created_at: 'x'});

        expect(targets.upcoming.value.items[0].score).toBe(8);
    });

    it('ignores an update ranked beyond the loaded rows', () => {
        setup([row(1, 5), row(2, 4)], 30);

        echo.map[UPDATED]({id: 99, name: 'Far', score: 0, vote: null, position: 25, version: 5, created_at: 'x'});
        vi.advanceTimersByTime(10000);

        expect(ids()).toEqual([1, 2]);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('reloads the queue narrowly when an unloaded request lands inside the window', () => {
        setup([row(1, 5), row(2, 4)], 30);

        echo.map[UPDATED]({id: 99, name: 'Moved', score: 9, vote: null, position: 1, version: 5, created_at: 'x'});
        expect(inertia.reload).not.toHaveBeenCalled();
        vi.advanceTimersByTime(3000);

        expect(inertia.reload).toHaveBeenCalledTimes(1);
        expect(inertia.reload).toHaveBeenCalledWith({only: ['upNext', 'upcoming']});
    });

    it('removes a request in place and counts a duplicate removal once', () => {
        setup([row(1, 5), row(2, 4), row(3, 3)]);

        echo.map[REMOVED]({id: 2, version: 7});
        echo.map[REMOVED]({id: 2, version: 7});

        expect(ids()).toEqual([1, 3]);
        expect(targets.upcoming.value.total).toBe(2);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('ignores a stale removal', () => {
        setup([row(1, 5)]);

        echo.map[UPDATED]({id: 1, name: 'Song 1', score: 5, vote: null, position: 1, version: 20, created_at: 'x'});
        echo.map[REMOVED]({id: 1, version: 10});

        expect(ids()).toEqual([1]);
    });

    it('refills the window with a narrow reload when a removal leaves a gap', () => {
        const items = Array.from({length: 10}, (_, index) => row(index + 1, 10 - index));
        setup(items, 25);

        echo.map[REMOVED]({id: 4, version: 7});
        vi.advanceTimersByTime(3000);

        expect(targets.upcoming.value.total).toBe(24);
        expect(inertia.reload).toHaveBeenCalledWith({only: ['upNext', 'upcoming']});
    });

    it('applies party state in place and does not reload for rating or progress changes', () => {
        setup([row(1, 5)]);

        echo.map['Party\\UpdatedEvent'](state(1));
        vi.advanceTimersByTime(10000);

        expect(targets.state.value.current?.id).toBe(1);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('reloads control, attention and the queue once when playback moves on', () => {
        setup([row(1, 5)]);

        echo.map['Party\\UpdatedEvent'](state(2));
        echo.map['Party\\UpdatedEvent'](state(3));
        vi.advanceTimersByTime(3000);

        expect(targets.state.value.current?.id).toBe(3);
        expect(inertia.reload).toHaveBeenCalledTimes(1);
        const only = (inertia.reload.mock.calls[0][0] as {only: string[]}).only;
        expect([...only].sort()).toEqual(['attention', 'control', 'upNext', 'upcoming']);
    });

    it('applies flagged requests in place with the pushed count', () => {
        setup([], 0, [flagged(1)]);

        echo.map['FlaggedRequestAdded']({...flagged(2), flaggedCount: 2});
        expect(targets.attention.value.flagged.map((item) => item.id)).toEqual([2, 1]);
        expect(targets.attention.value.flaggedTotal).toBe(2);

        echo.map['FlaggedRequestResolved']({id: 1, flaggedCount: 1});
        vi.advanceTimersByTime(10000);

        expect(targets.attention.value.flagged.map((item) => item.id)).toEqual([2]);
        expect(targets.attention.value.flaggedTotal).toBe(1);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('reloads attention when resolving leaves fewer flagged rows than are waiting', () => {
        setup([], 0, [flagged(1), flagged(2)]);
        targets.attention.value = {...targets.attention.value, flaggedTotal: 9};

        echo.map['FlaggedRequestResolved']({id: 1, flaggedCount: 8});
        vi.advanceTimersByTime(3000);

        expect(inertia.reload).toHaveBeenCalledWith({only: ['attention']});
    });

    it('reloads the volatile props after a reconnect', () => {
        setup([row(1, 5)]);

        echo.reconnect?.();

        expect(inertia.reload).toHaveBeenCalledWith({
            only: ['playerState', 'upNext', 'upcoming', 'control', 'attention'],
        });
    });

    it('refreshes connection health on an interval with jitter, since it has no push', () => {
        setup([row(1, 5)]);

        vi.advanceTimersByTime(15000);
        expect(inertia.reload).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1500);

        expect(inertia.reload).toHaveBeenCalledWith({only: ['control', 'attention']});
    });

    it('stops listening and clears timers on unmount', () => {
        setup([row(1, 5)]);

        echo.unmount?.();
        vi.advanceTimersByTime(60000);

        expect(echo.stopped).toContain(UPDATED);
        expect(inertia.reload).not.toHaveBeenCalled();
    });
});
