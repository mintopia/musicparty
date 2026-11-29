export type NotificationDestination = 'discord' | 'json';

export interface NotificationRow {
    event: string;
    label: string;
    description: string;
    url: string | null;
    enabled: boolean;
    disabled_reason: string | null;
    destination: NotificationDestination | null;
    last_sent_at: string | null;
    last_error: string | null;
    last_error_at: string | null;
}

export interface NotificationDraft {
    url: string;
    enabled: boolean;
}

export interface NotificationSecret {
    exists: boolean;
    revealed: string | null;
}

export const partyNotificationSecretUrl = (code: string): string => `/parties/${code}/notifications-secret`;

export const partyNotificationUrl = (code: string, event: string): string => `/parties/${code}/notifications/${event}`;

export const partyNotificationTestUrl = (code: string, event: string): string =>
    `${partyNotificationUrl(code, event)}/test`;

export const initialNotificationDraft = (row: NotificationRow): NotificationDraft => ({
    url: row.url ?? '',
    enabled: row.enabled,
});

export const isNotificationDirty = (draft: NotificationDraft, baseline: NotificationDraft): boolean =>
    draft.url.trim() !== baseline.url || draft.enabled !== baseline.enabled;

/** Mirrors NotificationDestination::detect on the server so the icon updates as the Owner types. */
export function detectDestination(url: string): NotificationDestination | null {
    const trimmed = url.trim();
    if (trimmed === '') {
        return null;
    }
    try {
        const parsed = new URL(trimmed);
        const isDiscordHost = /^(?:(?:canary|ptb)\.)?discord(?:app)?\.com$/.test(parsed.hostname);
        return isDiscordHost && parsed.pathname.startsWith('/api/webhooks/') ? 'discord' : 'json';
    } catch {
        return 'json';
    }
}

export const isHttpsUrl = (url: string): boolean => url.trim().toLowerCase().startsWith('https://');
