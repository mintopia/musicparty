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

const QUIET_FROM_HOUR = 2;
const QUIET_UNTIL_HOUR = 10;

const hourIn = (timezone: string | undefined, now: Date): number => {
    const format = (zone: string | undefined): number =>
        Number(
            new Intl.DateTimeFormat('en-GB', {hour: '2-digit', hourCycle: 'h23', timeZone: zone})
                .formatToParts(now)
                .find((part) => part.type === 'hour')?.value,
        );

    try {
        return format(timezone);
    } catch {
        return format(undefined);
    }
};

export const nextWhamageddonBumpHour = (timezone?: string, now: Date = new Date()): number => {
    const next = (hourIn(timezone, now) + 1) % 24;

    return next >= QUIET_FROM_HOUR && next < QUIET_UNTIL_HOUR ? QUIET_UNTIL_HOUR : next;
};

export const nextWhamageddonBump = (timezone?: string, now: Date = new Date()): string =>
    `${String(nextWhamageddonBumpHour(timezone, now)).padStart(2, '0')}:00`;
