const PROVIDER_ICONS: Record<string, string> = {
    discord: 'ti-brand-discord',
    spotify: 'ti-brand-spotify',
    spotifysearch: 'ti-brand-spotify',
    steam: 'ti-brand-steam',
    twitch: 'ti-brand-twitch',
    laravelpassport: 'ti-key',
};

/** Tabler class for a social provider code; unknown or missing codes get a generic key. */
export function providerIcon(code: string | null | undefined): string {
    return (
        (code !== null && code !== undefined && Object.hasOwn(PROVIDER_ICONS, code) && PROVIDER_ICONS[code]) || 'ti-key'
    );
}
