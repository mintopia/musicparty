import {beforeEach, describe, expect, it, vi} from 'vitest';
import {useQueueSync} from '@/composables/useQueueSync';
import type {TrackAnnotation} from '@/types';

const inertia = vi.hoisted(() => ({reload: vi.fn()}));
const echo = vi.hoisted(() => ({
    map: {} as Record<string, (payload: unknown) => void>,
    channel: '',
    stopped: [] as string[],
    unmount: null as null | (() => void),
    reconnect: null as null | (() => void),
}));

vi.mock('@inertiajs/vue3', () => ({
    router: inertia,
    usePage: () => ({props: {auth: {user: {id: 7}}}}),
}));
vi.mock('vue', async (original) => ({
    ...(await original<typeof import('vue')>()),
    onBeforeUnmount: (cb: () => void) => {
        echo.unmount = cb;
    },
}));
vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: (cb: () => void) => {
            echo.reconnect = cb;
        },
        privateChannel: (name: string) => {
            echo.channel = name;
            return {
                listen: (event: string, cb: (payload: unknown) => void) => {
                    echo.map[event] = cb;
                },
                stopListening: (event: string) => {
                    echo.stopped.push(event);
                },
            };
        },
    }),
}));

const UPDATED = 'UpcomingSong\\UpdatedEvent';
const REMOVED = 'UpcomingSong\\RemovedEvent';

function makeTrack(id: string, queue: Partial<TrackAnnotation['queue']> = {}): TrackAnnotation {
    return {
        id,
        queue: {
            in_queue: false,
            upcoming_id: null,
            score: 0,
            vote: null,
            requested_by: null,
            requested_by_you: false,
            requested_ago: null,
            ...queue,
        },
    } as TrackAnnotation;
}

describe('useQueueSync', () => {
    let track: TrackAnnotation;
    let other: TrackAnnotation;

    beforeEach(() => {
        inertia.reload.mockClear();
        echo.stopped = [];
        track = makeTrack('t1');
        other = makeTrack('t2');
        useQueueSync('ABC', ['tracks'], () => [track, other]);
    });

    it('applies an update in place without reloading', () => {
        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 3, user: 'sam', user_id: 7, version: 10});

        expect(echo.channel).toBe('party.ABC');
        expect(track.queue).toMatchObject({
            in_queue: true,
            upcoming_id: 5,
            score: 3,
            requested_by: 'sam',
            requested_by_you: true,
        });
        expect(other.queue.in_queue).toBe(false);
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('tracks others_voted from updates and clears it on removal', () => {
        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 3, user: 'sam', user_id: 7, others_voted: true});
        expect(track.queue.others_voted).toBe(true);

        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 3, user: 'sam', user_id: 7, version: 99});
        expect(track.queue.others_voted).toBe(false);

        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 3, user: 'sam', user_id: 7, others_voted: true});
        echo.map[REMOVED]({id: 5});
        expect(track.queue.others_voted).toBe(false);
    });

    it('labels a freshly created request as just now and an older one blank', () => {
        echo.map[UPDATED]({
            id: 5,
            provider_track_id: 't1',
            score: 1,
            user: 'sam',
            user_id: 2,
            created_at: new Date().toISOString(),
        });
        echo.map[UPDATED]({
            id: 6,
            provider_track_id: 't2',
            score: 1,
            user: 'sam',
            user_id: 2,
            created_at: new Date(Date.now() - 120_000).toISOString(),
        });

        expect(track.queue.requested_ago).toBe('just now');
        expect(other.queue.requested_ago).toBeNull();
    });

    it('keeps the viewer vote for the same request and never takes it from the payload', () => {
        track.queue = {...track.queue, in_queue: true, upcoming_id: 5, vote: 1};
        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 4, user: 'sam', user_id: 2, vote: -1, version: 10});

        expect(track.queue.vote).toBe(1);
        expect(track.queue.requested_by_you).toBe(false);
    });

    it('ignores a stale update and a stale update after removal', () => {
        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 3, user: 'sam', user_id: 2, version: 10});
        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 1, user: 'sam', user_id: 2, version: 9});
        expect(track.queue.score).toBe(3);

        echo.map[REMOVED]({id: 5, played: false, version: 11});
        echo.map[UPDATED]({id: 5, provider_track_id: 't1', score: 8, user: 'sam', user_id: 2, version: 10});
        expect(track.queue.in_queue).toBe(false);
        expect(track.queue.score).toBe(0);
    });

    it('clears the queue state on removal', () => {
        track.queue = {...track.queue, in_queue: true, upcoming_id: 5, score: 2, vote: 1, requested_by: 'sam'};
        echo.map[REMOVED]({id: 5, played: false, version: 1});

        expect(track.queue).toMatchObject({
            in_queue: false,
            upcoming_id: null,
            score: 0,
            vote: null,
            requested_by: null,
        });
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('leaves a played request alone', () => {
        track.queue = {...track.queue, in_queue: true, upcoming_id: 5};
        echo.map[REMOVED]({id: 5, played: true, version: 1});

        expect(track.queue.in_queue).toBe(true);
    });

    it('reloads the given props on reconnect', () => {
        echo.reconnect?.();

        expect(inertia.reload).toHaveBeenCalledWith({only: ['tracks']});
    });

    it('stops listening on unmount', () => {
        echo.unmount?.();

        expect(echo.stopped).toEqual([UPDATED, REMOVED]);
    });
});
