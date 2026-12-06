const STORAGE_KEY = 'musicparty.framingOrigin';
const DEFAULT_PORTS: Record<string, string> = {'http:': '80', 'https:': '443'};
const PATTERN = /^(https?):\/\/(\*\.)?([^:/]+)(?::(\d+))?$/;

function isFramed(): boolean {
    return window.self !== window.top;
}

function originOf(url: string): string | null {
    try {
        const {origin} = new URL(url);
        return origin === 'null' ? null : origin;
    } catch {
        return null;
    }
}

/**
 * Firefox has no location.ancestorOrigins, so the frame's first referrer stands in for the site framing it.
 * sessionStorage in a frame is partitioned by top-level site, so the value cannot leak to another embedder.
 */
export function rememberFramingOrigin(): void {
    if (!isFramed()) {
        return;
    }
    const origin = originOf(document.referrer);
    if (origin !== null && origin !== window.location.origin) {
        window.sessionStorage.setItem(STORAGE_KEY, origin);
    }
}

function framingOrigin(): string | null {
    const ancestors = window.location.ancestorOrigins as ArrayLike<string> | undefined;
    if (ancestors !== undefined && ancestors.length > 0) {
        return ancestors[ancestors.length - 1] ?? null;
    }
    return window.sessionStorage.getItem(STORAGE_KEY);
}

function matches(origin: string, pattern: string): boolean {
    const parts = PATTERN.exec(pattern.toLowerCase());
    if (parts === null) {
        return false;
    }
    const [, scheme, wildcard, host, port] = parts;
    const url = new URL(origin);
    const protocol = `${scheme}:`;
    const portOf = (value: string) => (value === '' || value === DEFAULT_PORTS[protocol] ? '' : value);
    const hostMatches = wildcard ? url.hostname.endsWith(`.${host}`) : url.hostname === host;

    return url.protocol === protocol && hostMatches && portOf(url.port) === portOf(port ?? '');
}

/**
 * Not a security boundary: it only decides whether a framed Login page offers in-frame sign-in or a new tab.
 */
export function canSignInHere(allowedOrigins: readonly string[]): boolean {
    if (!isFramed()) {
        return true;
    }
    const origin = framingOrigin();

    return origin !== null && allowedOrigins.some((pattern) => matches(origin, pattern));
}
