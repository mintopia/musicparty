import {describe, expect, it, vi} from 'vitest';
import {dateFormatter, formatPlaysAt} from '@/lib/dateFormat';

describe('dateFormatter', () => {
    it('constructs one formatter per locale and options', () => {
        const spy = vi.spyOn(Intl, 'DateTimeFormat');
        const first = dateFormatter('en-GB', {timeZone: 'Pacific/Auckland', hour: '2-digit'});
        const second = dateFormatter('en-GB', {timeZone: 'Pacific/Auckland', hour: '2-digit'});
        expect(second).toBe(first);
        expect(spy).toHaveBeenCalledTimes(1);
        expect(dateFormatter('en-GB', {timeZone: 'UTC', hour: '2-digit'})).not.toBe(first);
        spy.mockRestore();
    });

    it('does not cache an invalid time zone', () => {
        expect(() => dateFormatter('en-GB', {timeZone: 'Not/AZone'})).toThrow(RangeError);
        expect(() => dateFormatter('en-GB', {timeZone: 'Not/AZone'})).toThrow(RangeError);
    });
});

describe('formatPlaysAt', () => {
    const now = new Date('2030-01-01T10:00:00Z');
    const time = (iso: string): string =>
        new Intl.DateTimeFormat(undefined, {timeStyle: 'short', timeZone: 'UTC'}).format(new Date(iso));

    it('shows only the time for today in the party time zone', () => {
        expect(formatPlaysAt('2030-01-01T20:30:00Z', 'UTC', now)).toBe(time('2030-01-01T20:30:00Z'));
    });

    it('adds the date for another day', () => {
        expect(formatPlaysAt('2030-01-03T20:30:00Z', 'UTC', now)).toBe(`Jan 3, ${time('2030-01-03T20:30:00Z')}`);
    });
});
