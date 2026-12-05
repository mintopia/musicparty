const formatters = new Map<string, Intl.DateTimeFormat>();

/** Memoised Intl.DateTimeFormat; construction costs far more than format(). */
export function dateFormatter(locale: string | undefined, options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat {
    const key = `${locale ?? ''}|${JSON.stringify(options)}`;
    let formatter = formatters.get(key);
    if (formatter === undefined) {
        formatter = new Intl.DateTimeFormat(locale, options);
        formatters.set(key, formatter);
    }

    return formatter;
}

export function formatPlaysAt(iso: string, timeZone: string, now: Date = new Date()): string {
    const day = (value: Date): string => dateFormatter('en-CA', {timeZone}).format(value);
    const date = new Date(iso);
    const time = dateFormatter(undefined, {timeStyle: 'short', timeZone}).format(date);
    if (day(date) === day(now)) {
        return time;
    }

    return `${dateFormatter(undefined, {month: 'short', day: 'numeric', timeZone}).format(date)}, ${time}`;
}
