import {router, usePage} from '@inertiajs/vue3';
import {onBeforeUnmount} from 'vue';
import {useEcho} from '@/composables/useEcho';
import type {SharedProps, TrackAnnotation} from '@/types';

type Subscription = {
    listen<T>(event: string, cb: (payload: T) => void): unknown;
    stopListening(event: string, cb?: (payload: never) => void): unknown;
};

type UpdatedPayload = {
    id: number;
    provider_track_id: string;
    score: number;
    user: string | null;
    user_id: number | null;
    created_at?: string | null;
    version?: number;
};

type RemovedPayload = {id: number; played?: boolean; version?: number};

const UPDATED = 'UpcomingSong\\UpdatedEvent';
const REMOVED = 'UpcomingSong\\RemovedEvent';

const FRESH_SECONDS = 60;

function freshAgo(createdAt: string | null | undefined): string | null {
    const created = createdAt ? Date.parse(createdAt) : Number.NaN;

    return Date.now() - created < FRESH_SECONDS * 1000 ? 'just now' : null;
}

export function useQueueSync(party: string, only: string[], tracks: () => TrackAnnotation[]): void {
    const appliedVersions = new Map<number, number>();
    const viewerId = usePage<SharedProps>().props.auth.user?.id ?? null;

    const isStale = (id: number, version: number | undefined): boolean => {
        if (version === undefined) {
            return false;
        }
        if (version < (appliedVersions.get(id) ?? 0)) {
            return true;
        }
        appliedVersions.set(id, version);

        return false;
    };

    const applyUpdate = (payload: UpdatedPayload): void => {
        if (isStale(payload.id, payload.version)) {
            return;
        }
        tracks()
            .filter((track) => track.id === payload.provider_track_id)
            .forEach((track) => {
                const sameRequest = track.queue.upcoming_id === payload.id;
                track.queue = {
                    ...track.queue,
                    in_queue: true,
                    upcoming_id: payload.id,
                    score: payload.score,
                    vote: sameRequest ? track.queue.vote : null,
                    requested_by: payload.user,
                    requested_by_you: viewerId !== null && payload.user_id === viewerId,
                    requested_ago: sameRequest ? track.queue.requested_ago : freshAgo(payload.created_at),
                };
            });
    };

    const applyRemoval = (payload: RemovedPayload): void => {
        if (isStale(payload.id, payload.version) || payload.played) {
            return;
        }
        tracks()
            .filter((track) => track.queue.upcoming_id === payload.id)
            .forEach((track) => {
                track.queue = {
                    ...track.queue,
                    in_queue: false,
                    upcoming_id: null,
                    score: 0,
                    vote: null,
                    requested_by: null,
                    requested_by_you: false,
                    requested_ago: null,
                };
            });
    };

    const echo = useEcho();
    const channel = echo.privateChannel(`party.${party}`) as Subscription;
    echo.onReconnect(() => router.reload({only}));
    channel.listen<UpdatedPayload>(UPDATED, applyUpdate);
    channel.listen<RemovedPayload>(REMOVED, applyRemoval);

    onBeforeUnmount(() => {
        channel.stopListening(UPDATED, applyUpdate);
        channel.stopListening(REMOVED, applyRemoval);
    });
}
