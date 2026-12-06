import {ref} from 'vue';
import {mount} from '@vue/test-utils';
import {beforeEach, describe, expect, it, vi} from 'vitest';
import PartyPlayer from '../components/PartyPlayer.vue';
import TvPlayer from '../components/TvPlayer.vue';
import Upcoming from '../components/Upcoming.vue';
import {isWhamageddon, nextWhamageddonBump} from '../lib/decoration';

vi.mock('@ts-pro/vue-eternal-loading', () => ({VueEternalLoading: {template: '<div />'}}));
vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({props: {flash: {}, auth: {user: null, parties: []}}}),
    router: {reload: vi.fn()},
}));
vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: () => undefined,
        trackConnection: () => ref(true),
        publicChannel: () => ({listen: () => undefined}),
        privateChannel: () => ({listen: () => undefined}),
    }),
}));

const wham = {class: 'whamageddon', displayName: 'Whamageddon'};

const track = (extra: Record<string, unknown> = {}) => ({
    provider_track_id: 'last-christmas',
    name: 'Last Christmas',
    artists: [{name: 'Wham!'}],
    album: {name: 'Make It Big', image_url: ''},
    length: 275000,
    score: 3,
    user: null,
    css_classes: '',
    fallback_name: 'From fallback playlist',
    ...extra,
});

const normal = (extra: Record<string, unknown> = {}) =>
    track({provider_track_id: 'hotel', name: 'Hotel California', artists: [{name: 'Eagles'}], ...extra});

const queueRow = (extra: Record<string, unknown> = {}) => ({
    ...track({decoration: wham, css_classes: 'whamageddon', ...extra}),
    id: 1,
    vote: 0,
    created_at: '2030-01-01T00:00:00Z',
});

const mountQueue = (songs: unknown[], canDownvote = true) =>
    mount(Upcoming, {props: {party: 'ABC', timezone: 'UTC', canDownvote, initialState: songs as never}});

describe('isWhamageddon', () => {
    it('matches the decoration class or the css classes and nothing else', () => {
        expect(isWhamageddon({decoration: {class: 'x whamageddon'}})).toBe(true);
        expect(isWhamageddon({css_classes: 'whamageddon'})).toBe(true);
        expect(isWhamageddon({css_classes: 'boosted', decoration: {class: 'boosted'}})).toBe(false);
        expect(isWhamageddon(null)).toBe(false);
    });
});

describe('nextWhamageddonBump', () => {
    it('is the next top of the hour outside quiet hours', () => {
        expect(nextWhamageddonBump('UTC', new Date('2030-01-01T20:15:00Z'))).toBe('21:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-01T23:30:00Z'))).toBe('00:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T00:59:00Z'))).toBe('01:00');
    });

    const quiet = (quietFrom: number, quietUntil: number) => ({quietFrom, quietUntil});

    it('skips the configured quiet hours straight to their end', () => {
        const defaults = quiet(2, 10);

        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T01:30:00Z'), defaults)).toBe('10:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T05:00:00Z'), defaults)).toBe('10:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T09:00:00Z'), defaults)).toBe('10:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T10:00:00Z'), defaults)).toBe('11:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T01:00:00Z'), quiet(4, 8))).toBe('02:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T03:30:00Z'), quiet(4, 8))).toBe('08:00');
    });

    it('handles quiet hours that wrap midnight', () => {
        const wrapping = quiet(22, 6);

        expect(nextWhamageddonBump('UTC', new Date('2030-01-01T20:30:00Z'), wrapping)).toBe('21:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-01T21:30:00Z'), wrapping)).toBe('06:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-01T23:30:00Z'), wrapping)).toBe('06:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T03:00:00Z'), wrapping)).toBe('06:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T06:00:00Z'), wrapping)).toBe('07:00');
    });

    it('never skips when quiet hours are absent or empty', () => {
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T04:30:00Z'))).toBe('05:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T04:30:00Z'), {})).toBe('05:00');
        expect(nextWhamageddonBump('UTC', new Date('2030-01-02T04:30:00Z'), quiet(5, 5))).toBe('05:00');
    });

    it('reads the hour in the party timezone', () => {
        const at = new Date('2030-01-01T20:15:00Z');

        expect(nextWhamageddonBump('America/New_York', at)).toBe('16:00');
        expect(nextWhamageddonBump('Not/AZone', at)).toMatch(/^\d\d:00$/);
    });
});

describe('Whamageddon queue row', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2030-01-01T20:15:00Z'));
        return () => vi.useRealTimers();
    });

    it('becomes a crimson takeover row with the word, the info line and a prominent downvote', async () => {
        const wrapper = mountQueue([queueRow(), {...normal(), id: 2, vote: 0, created_at: '2030-01-01T00:00:00Z'}]);
        await wrapper.vm.$nextTick();

        const rows = wrapper.findAll('[data-test="track-row"]');
        expect(rows[0].classes()).toEqual(expect.arrayContaining(['wham-row', 'whamageddon']));
        expect(rows[0].get('[data-test="wham-word"]').text()).toBe('Whamageddon');
        expect(rows[0].get('[data-test="wham-track"]').text()).toBe('Last Christmas');
        expect(rows[0].get('[data-test="wham-info"]').text()).toBe('Climbs every hour · next at 21:00');
        expect(rows[0].get('[data-test="downvote"]').text()).toBe('Vote it down');
        expect(rows[0].get('[data-test="downvote"]').attributes('aria-label')).toBe('Vote it down: Last Christmas');
        expect(rows[0].get('[data-test="wham-snow"]').classes()).toContain('is-light');
        expect(rows[1].find('[data-test="wham-snow"]').exists()).toBe(false);
        expect(rows[1].classes()).not.toContain('wham-row');
        expect(rows[1].find('[data-test="wham-word"]').exists()).toBe(false);
        expect(rows[1].find('[data-test="vote-down-text"]').exists()).toBe(false);
    });

    it('computes the next bump from the quiet hours on the decoration', async () => {
        vi.setSystemTime(new Date('2030-01-01T21:30:00Z'));
        const wrapper = mountQueue([queueRow({decoration: {...wham, quietFrom: 22, quietUntil: 6}})]);
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="wham-info"]').text()).toBe('Climbs every hour · next at 06:00');
    });

    it('keeps the same info line when downvotes are off', async () => {
        const wrapper = mountQueue([queueRow()], false);
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="wham-info"]').text()).toBe('Climbs every hour · next at 21:00');
        expect(wrapper.find('[data-test="downvote"]').exists()).toBe(false);
    });
});

describe('Whamageddon up next', () => {
    const player = (next: unknown) =>
        mount(PartyPlayer, {
            props: {code: 'ABC', initialState: {now: normal(), next, current: null, status: null} as never},
        });

    it('warns that it is incoming in the guest player', async () => {
        const wrapper = player(track({decoration: wham}));
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="up-next"]').classes()).toContain('wham-next');
        expect(wrapper.get('[data-test="wham-tag"]').text()).toBe('Whamageddon incoming');
        expect(wrapper.get('[data-test="up-next"]').text()).toMatch(/incoming\s+· Wham!/);
    });

    it('spaces the artists separator in the guest up next bar', async () => {
        const wrapper = player(normal());
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="up-next"]').text()).toContain('Hotel California · Eagles');
    });

    it('warns that it is incoming on the TV', async () => {
        const wrapper = mount(TvPlayer, {
            props: {
                code: 'ABC',
                state: {
                    name: 'P',
                    now: normal(),
                    next: track({decoration: wham}),
                    current: null,
                    status: null,
                    show_qrcode: false,
                } as never,
            },
        });
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="up-next"]').classes()).toContain('wham-next');
        expect(wrapper.get('[data-test="wham-tag"]').text()).toBe('Whamageddon incoming');
    });

    it('leaves a normal next track alone', async () => {
        const wrapper = player(normal());
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="up-next"]').classes()).not.toContain('wham-next');
        expect(wrapper.find('[data-test="wham-tag"]').exists()).toBe(false);
    });
});

describe('Whamageddon now playing', () => {
    const current = {id: 1, provider_track_id: 'last-christmas', user: null, rating: 3};

    it('takes over the guest player while it plays', async () => {
        const wrapper = mount(PartyPlayer, {
            props: {
                code: 'ABC',
                initialState: {
                    now: track({decoration: wham}),
                    next: normal(),
                    current,
                    status: null,
                } as never,
            },
        });
        await wrapper.vm.$nextTick();

        expect(wrapper.find('.now-playing-backdrop').classes()).toContain('is-wham');
        expect(wrapper.find('[data-test="wham-snow"]').exists()).toBe(true);
        expect(wrapper.get('[data-test="wham-word"]').text()).toBe('Whamageddon');
        expect(wrapper.get('[data-test="now-name"]').text()).toBe('Last Christmas');
        expect(wrapper.get('[data-test="up-next"]').text()).toContain('Hotel California');
        expect(wrapper.text()).toContain('Everyone listening is out.');
    });

    it('takes over the TV and keeps the party name, join code and up next', async () => {
        const wrapper = mount(TvPlayer, {
            props: {
                code: 'JOIN',
                state: {
                    name: 'Friday Party',
                    now: track({decoration: wham}),
                    next: normal(),
                    current,
                    status: null,
                    show_qrcode: false,
                } as never,
            },
        });
        await wrapper.vm.$nextTick();

        expect(wrapper.find('.now-playing-backdrop').classes()).toContain('is-wham');
        expect(wrapper.get('[data-test="wham-word"]').text()).toBe('Whamageddon');
        expect(wrapper.get('[data-test="now-name"]').text()).toBe('Last Christmas');
        expect(wrapper.text()).toContain('Friday Party');
        expect(wrapper.get('[data-test="join-code"]').text()).toBe('JOIN');
        expect(wrapper.get('[data-test="up-next"]').text()).toContain('Hotel California');
    });

    it('leaves a normal track alone on both surfaces', async () => {
        const guest = mount(PartyPlayer, {
            props: {code: 'ABC', initialState: {now: normal(), next: null, current: null, status: null} as never},
        });
        const tv = mount(TvPlayer, {
            props: {
                code: 'ABC',
                state: {name: 'P', now: normal(), next: null, current: null, status: null, show_qrcode: false} as never,
            },
        });
        await guest.vm.$nextTick();

        for (const wrapper of [guest, tv]) {
            expect(wrapper.find('.now-playing-backdrop').classes()).not.toContain('is-wham');
            expect(wrapper.find('[data-test="wham-word"]').exists()).toBe(false);
            expect(wrapper.find('[data-test="wham-snow"]').exists()).toBe(false);
        }
    });
});
