import {dateFormatter} from '@/lib/dateFormat';
import type {LegacyTrack, TrackDecoration} from '@/types';

export const legacyRowClasses = (track: LegacyTrack): string => {
    const classes = (track.css_classes ?? '').split(/\s+/).filter(Boolean);

    for (const extra of (track.decoration?.class ?? '').split(/\s+/).filter(Boolean)) {
        if (!classes.includes(extra)) {
            classes.push(extra);
        }
    }

    return ['row', 'g-2', 'align-items-center', ...classes].join(' ');
};

export const legacyFallbackName = (track: LegacyTrack): string | null =>
    track.decoration?.displayName ?? track.fallback_name;

export const legacyAccentStyle = (track: LegacyTrack): Record<string, string> | undefined =>
    track.decoration?.accent ? {borderLeft: `4px solid ${track.decoration.accent}`} : undefined;

interface Decorated {
    css_classes?: string | null;
    decoration?: TrackDecoration | null;
}

const WHAMAGEDDON_CLASS = 'whamageddon';

export const isWhamageddon = (track: Decorated | null | undefined): boolean => {
    if (!track) {
        return false;
    }

    return `${track.css_classes ?? ''} ${track.decoration?.class ?? ''}`.split(/\s+/).includes(WHAMAGEDDON_CLASS);
};

export const whamageddonName = (track: Decorated): string => track.decoration?.displayName ?? 'Whamageddon';

const hourIn = (timezone: string | undefined, now: Date): number => {
    const format = (zone: string | undefined): number =>
        Number(
            dateFormatter('en-GB', {hour: '2-digit', hourCycle: 'h23', timeZone: zone})
                .formatToParts(now)
                .find((part) => part.type === 'hour')?.value,
        );

    try {
        return format(timezone);
    } catch {
        return format(undefined);
    }
};

const inQuietHours = (hour: number, from: number, until: number): boolean => {
    if (from === until) {
        return false;
    }

    return from < until ? hour >= from && hour < until : hour >= from || hour < until;
};

export const nextWhamageddonBumpHour = (
    timezone?: string,
    now: Date = new Date(),
    decoration?: TrackDecoration | null,
): number => {
    const next = (hourIn(timezone, now) + 1) % 24;
    const from = decoration?.quietFrom;
    const until = decoration?.quietUntil;

    return from !== undefined && until !== undefined && inQuietHours(next, from, until) ? until : next;
};

export const nextWhamageddonBump = (
    timezone?: string,
    now: Date = new Date(),
    decoration?: TrackDecoration | null,
): string => `${String(nextWhamageddonBumpHour(timezone, now, decoration)).padStart(2, '0')}:00`;
