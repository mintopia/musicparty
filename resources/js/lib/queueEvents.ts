import type {LegacyUpcomingSong} from '@/types';

export function createVersionGuard(): (id: number, version: number | undefined) => boolean {
    const applied = new Map<number, number>();

    return (id, version) => {
        if (version === undefined) {
            return false;
        }
        if (version < (applied.get(id) ?? 0)) {
            return true;
        }
        applied.set(id, version);

        return false;
    };
}

export function sortQueue<T extends LegacyUpcomingSong>(list: T[]): void {
    list.sort((alpha, bravo) => {
        if (Boolean(alpha.held) !== Boolean(bravo.held)) {
            return alpha.held ? 1 : -1;
        }
        if (Boolean(alpha.scheduled_for) !== Boolean(bravo.scheduled_for)) {
            return alpha.scheduled_for ? -1 : 1;
        }
        if (alpha.scheduled_for && bravo.scheduled_for) {
            const byTime = Date.parse(alpha.scheduled_for) - Date.parse(bravo.scheduled_for);
            if (byTime !== 0) {
                return Math.sign(byTime);
            }
        }
        if (alpha.score !== bravo.score) {
            return Math.sign(bravo.score - alpha.score);
        }
        const diff = Math.sign(Date.parse(alpha.created_at) - Date.parse(bravo.created_at));

        return diff === 0 ? Math.sign(alpha.id - bravo.id) : diff;
    });
}

export function withoutItem<T extends {id: number}>(list: T[], id: number): T[] {
    return list.filter((song) => song.id !== id);
}

export function upsertItem<T extends LegacyUpcomingSong>(list: T[], item: T, fromBroadcast = false): T[] {
    const index = list.findIndex((existing) => existing.id === item.id);
    if (index === -1) {
        return [...list, item];
    }
    if (fromBroadcast) {
        item.vote = list[index].vote;
        item.held ??= list[index].held;
    }
    const next = [...list];
    next.splice(index, 1, item);

    return next;
}

export function placeItem<T extends LegacyUpcomingSong>(list: T[], item: T): T[] {
    if (item.position === undefined) {
        const next = [...list];
        sortQueue(next);

        return next;
    }
    const next = withoutItem(list, item.id);
    next.splice(Math.min(item.position - 1, next.length), 0, item);

    return next;
}

export function isBeyondLoadedRows(
    list: LegacyUpcomingSong[],
    payload: LegacyUpcomingSong,
    complete: boolean,
): boolean {
    return (
        !list.some((song) => song.id === payload.id) &&
        payload.position !== undefined &&
        !complete &&
        payload.position > list.length + 1
    );
}

export function applyQueueUpdate<T extends LegacyUpcomingSong>(list: T[], payload: T, complete: boolean): T[] {
    if (isBeyondLoadedRows(list, payload, complete)) {
        return list;
    }
    const existed = list.some((song) => song.id === payload.id);
    const merged = upsertItem(list, payload, true);
    if (payload.random_order && existed) {
        return merged;
    }

    return placeItem(merged, merged.find((song) => song.id === payload.id) ?? payload);
}
