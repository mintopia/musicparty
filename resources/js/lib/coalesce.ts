export type Coalescer = {touch: () => void; flushNow: () => void; cancel: () => void};

export function createCoalescer(flush: () => void, quietMs = 150, maxMs = 420): Coalescer {
    let quiet: ReturnType<typeof setTimeout> | null = null;
    let ceiling: ReturnType<typeof setTimeout> | null = null;

    function cancel(): void {
        if (quiet !== null) {
            clearTimeout(quiet);
        }
        if (ceiling !== null) {
            clearTimeout(ceiling);
        }
        quiet = null;
        ceiling = null;
    }

    function flushNow(): void {
        cancel();
        flush();
    }

    function touch(): void {
        if (quiet !== null) {
            clearTimeout(quiet);
        }
        quiet = setTimeout(flushNow, quietMs);
        ceiling ??= setTimeout(flushNow, maxMs);
    }

    return {touch, flushNow, cancel};
}
