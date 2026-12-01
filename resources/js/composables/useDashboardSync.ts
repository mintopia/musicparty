import {router} from '@inertiajs/vue3';
import {onBeforeUnmount, type Ref} from 'vue';
import {DASHBOARD_RECONNECT_JITTER_MS, useEcho} from '@/composables/useEcho';
import {applyQueueUpdate, createVersionGuard, withoutItem} from '@/lib/queueEvents';
import type {DashboardProps, DashboardRequest, FlaggedRequest, LegacyPartyState, LegacyUpcomingSong} from '@/types';

type Subscription = {
    listen<T>(event: string, cb: (payload: T) => void): unknown;
    stopListening(event: string, cb?: (payload: never) => void): unknown;
};

type RemovedPayload = {id: number; played?: boolean; version?: number};
type FlaggedAddedPayload = FlaggedRequest & {flaggedCount: number};
type FlaggedResolvedPayload = {id: number; flaggedCount: number};

export type DashboardSyncTargets = {
    state: Ref<LegacyPartyState>;
    upNext: Ref<DashboardRequest[]>;
    upcoming: Ref<DashboardProps['upcoming']>;
    attention: Ref<DashboardProps['attention']>;
};

export const UP_NEXT_SIZE = 3;
export const UPCOMING_SIZE = 10;
export const FLAGGED_SIZE = 5;

const HEALTH_REFRESH_MS = 15000;
const BROADCAST_JITTER_MS = 3000;
const RECONNECT_ONLY = ['playerState', 'upNext', 'upcoming', 'control', 'attention'];

export function useDashboardSync(code: string, targets: DashboardSyncTargets): {connected: Ref<boolean>} {
    const isStale = createVersionGuard();
    const countedRemovals = new Set<number>();
    const pending = new Set<string>();
    let timer: ReturnType<typeof setTimeout> | null = null;

    const scheduleReload = (keys: string[]): void => {
        keys.forEach((key) => pending.add(key));
        if (timer !== null) {
            return;
        }
        timer = setTimeout(() => {
            timer = null;
            const only = [...pending];
            pending.clear();
            router.reload({only});
        }, Math.random() * BROADCAST_JITTER_MS);
    };

    const setQueue = (items: DashboardRequest[], total: number): void => {
        targets.upcoming.value = {items: items.slice(0, UPCOMING_SIZE), total: Math.max(total, 0)};
        targets.upNext.value = items.slice(0, UP_NEXT_SIZE);
    };

    const isComplete = (): boolean => targets.upcoming.value.total <= targets.upcoming.value.items.length;

    const onParty = (payload: LegacyPartyState): void => {
        const previous = targets.state.value;
        targets.state.value = payload;
        const changed =
            payload.current?.id !== previous.current?.id || payload.status?.isPlaying !== previous.status?.isPlaying;
        if (changed) {
            scheduleReload(['control', 'attention', 'upNext', 'upcoming']);
        }
    };

    const onQueueUpdated = (payload: LegacyUpcomingSong): void => {
        if (isStale(payload.id, payload.version)) {
            return;
        }
        countedRemovals.delete(payload.id);
        const {items, total} = targets.upcoming.value;
        const complete = isComplete();
        const sent = items.filter((item) => item.sent);
        const queued = items.filter((item) => !item.sent);
        const sentMatch = sent.find((item) => item.id === payload.id);

        if (sentMatch !== undefined) {
            const merged = {...payload, vote: sentMatch.vote, sent: true} as DashboardRequest;
            setQueue(
                items.map((item) => (item.id === payload.id ? merged : item)),
                total,
            );

            return;
        }
        const known = queued.some((item) => item.id === payload.id);
        const row = {...payload, sent: false} as DashboardRequest;
        const next = applyQueueUpdate(queued, row, complete);
        const landed = next.some((item) => item.id === payload.id);
        if (!known && landed && !complete) {
            scheduleReload(['upNext', 'upcoming']);

            return;
        }
        setQueue([...sent, ...next], known || !landed ? total : total + 1);
    };

    const onQueueRemoved = (payload: RemovedPayload): void => {
        if (isStale(payload.id, payload.version)) {
            return;
        }
        const {items, total} = targets.upcoming.value;
        const present = items.some((item) => item.id === payload.id);
        if (!present && countedRemovals.has(payload.id)) {
            return;
        }
        countedRemovals.add(payload.id);
        const remaining = withoutItem(items, payload.id);
        const nextTotal = total - 1;
        setQueue(remaining, nextTotal);
        if (remaining.length < Math.min(UPCOMING_SIZE, nextTotal)) {
            scheduleReload(['upNext', 'upcoming']);
        }
    };

    const onFlaggedAdded = (payload: FlaggedAddedPayload): void => {
        const {flaggedCount, ...item} = payload;
        const flagged = targets.attention.value.flagged;
        targets.attention.value = {
            ...targets.attention.value,
            flagged: flagged.some((existing) => existing.id === item.id)
                ? flagged
                : [item as FlaggedRequest, ...flagged].slice(0, FLAGGED_SIZE),
            flaggedTotal: flaggedCount,
        };
    };

    const onFlaggedResolved = (payload: FlaggedResolvedPayload): void => {
        const flagged = withoutItem(targets.attention.value.flagged, payload.id);
        targets.attention.value = {...targets.attention.value, flagged, flaggedTotal: payload.flaggedCount};
        if (flagged.length < Math.min(FLAGGED_SIZE, payload.flaggedCount)) {
            scheduleReload(['attention']);
        }
    };

    const echo = useEcho();
    const party = echo.publicChannel(`party.${code}`) as Subscription;
    const queue = echo.privateChannel(`party.${code}`) as Subscription;
    const managers = echo.privateChannel(`party.${code}.managers`) as Subscription;

    party.listen('Party\\UpdatedEvent', onParty);
    queue.listen('UpcomingSong\\UpdatedEvent', onQueueUpdated);
    queue.listen('UpcomingSong\\RemovedEvent', onQueueRemoved);
    managers.listen('FlaggedRequestAdded', onFlaggedAdded);
    managers.listen('FlaggedRequestResolved', onFlaggedResolved);
    // Encore connecting and a player going quiet change connection health without any event.
    const connectionTimer = setInterval(() => scheduleReload(['control', 'attention']), HEALTH_REFRESH_MS);
    echo.onReconnect(() => router.reload({only: RECONNECT_ONLY}), DASHBOARD_RECONNECT_JITTER_MS);
    const connected = echo.trackConnection();

    onBeforeUnmount(() => {
        clearInterval(connectionTimer);
        party.stopListening('Party\\UpdatedEvent', onParty);
        queue.stopListening('UpcomingSong\\UpdatedEvent', onQueueUpdated);
        queue.stopListening('UpcomingSong\\RemovedEvent', onQueueRemoved);
        managers.stopListening('FlaggedRequestAdded', onFlaggedAdded);
        managers.stopListening('FlaggedRequestResolved', onFlaggedResolved);
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    });
    return {connected};
}
