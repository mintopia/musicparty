import {ref} from 'vue';
import {mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import PartyPlayer from '../components/PartyPlayer.vue';
import TvPlayer from '../components/TvPlayer.vue';
import Upcoming from '../components/Upcoming.vue';
import {legacyAccentStyle} from '../lib/decoration';

vi.mock('@ts-pro/vue-eternal-loading', () => ({VueEternalLoading: {template: '<div />'}}));
vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({props: {flash: {}, auth: {user: null, parties: []}}}),
    router: {reload: vi.fn()},
}));

const echo = vi.hoisted(() => ({
    publicNames: [] as string[],
    privateNames: [] as string[],
    handlers: {} as Record<string, (payload: unknown) => void>,
}));

vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: () => undefined,
        trackConnection: () => ref(true),
        publicChannel: (name: string) => {
            echo.publicNames.push(name);
            return {listen: (event: string, cb: (payload: unknown) => void) => void (echo.handlers[event] = cb)};
        },
        privateChannel: (name: string) => {
            echo.privateNames.push(name);
            return {listen: (event: string, cb: (payload: unknown) => void) => void (echo.handlers[event] = cb)};
        },
    }),
}));

const decoration = {label: 'Boosted', accent: '#ff0000', class: 'mod-row', displayName: 'Mod Track'};

const track = (extra: Record<string, unknown> = {}) => ({
    provider_track_id: 't1',
    name: 'Song',
    artists: [{name: 'A'}],
    album: {name: 'Al', image_url: ''},
    length: 200000,
    score: 1,
    user: null,
    css_classes: '',
    fallback_name: 'From fallback playlist',
    ...extra,
});

const echoStub = () => {
    (window as unknown as {Echo: unknown}).Echo = {
        channel: () => ({listen: () => {}}),
        private: () => ({listen: () => {}}),
    };
};

describe('legacyAccentStyle', () => {
    it('returns a left border only when an accent is set', () => {
        expect(legacyAccentStyle(track({decoration}) as never)).toEqual({borderLeft: '4px solid #ff0000'});
        expect(legacyAccentStyle(track() as never)).toBeUndefined();
    });
});

describe('legacy decoration rendering', () => {
    beforeEach(echoStub);

    it('renders label and accent in the queue view', async () => {
        const wrapper = mount(Upcoming, {
            props: {
                party: 'ABC',
                timezone: 'UTC',
                initialState: [{...track({decoration}), id: 1, vote: 0, created_at: '2030-01-01T00:00:00Z'}],
            },
        });

        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="decoration-label"]').text()).toBe('Boosted');
        expect(wrapper.find('[data-test="track-row"]').attributes('style')).toContain('border-left');
    });

    it('renders label and accent in the up next view', async () => {
        const wrapper = mount(PartyPlayer, {
            props: {
                code: 'ABC',
                initialState: {now: track(), next: track({decoration}), current: null, status: null} as never,
            },
        });

        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="decoration-label"]').text()).toBe('Boosted');
        expect(wrapper.find('[data-test="decoration-label"]').attributes('style')).toContain('rgb(255, 0, 0)');
    });

    it('renders label, accent and display name for the next track on the TV view', async () => {
        const wrapper = mount(TvPlayer, {
            props: {
                code: 'ABC',

                state: {
                    name: 'P',
                    now: track(),
                    next: track({decoration}),
                    current: {id: 1, provider_track_id: 't1', user: null, rating: 0},
                    status: null,
                    show_qrcode: false,
                },
            },
        });

        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="decoration-label"]').text()).toBe('Boosted');
        expect(wrapper.get('[data-test="up-next"]').attributes('style')).toContain('border-top-color: rgb(255, 0, 0)');
        expect(wrapper.text()).toContain('Mod Track');
    });
});

describe('TvPlayer progress', () => {
    beforeEach(() => {
        echoStub();
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2030-01-01T00:01:00Z'));
    });
    afterEach(() => vi.useRealTimers());

    it('interpolates from sampledAt and progressMs', async () => {
        const wrapper = mount(TvPlayer, {
            props: {
                code: 'ABC',

                state: {
                    name: 'P',
                    now: track(),
                    next: null,
                    current: {id: 1, provider_track_id: 't1', user: null, rating: 0},
                    status: {
                        isPlaying: true,
                        sampledAt: '2030-01-01T00:00:30Z',
                        progressMs: 10000,
                        length: 200000,
                    },
                    show_qrcode: false,
                },
            },
        });

        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('0:40');
    });
});

describe('legacy player channel subscriptions', () => {
    afterEach(() => {
        delete (window as unknown as {Echo?: unknown}).Echo;
        echo.publicNames.length = 0;
        echo.privateNames.length = 0;
    });

    it('subscribes the queue to the private party.{code} channel', async () => {
        mount(Upcoming, {props: {party: 'ABC', timezone: 'UTC', initialState: []}});

        expect(echo.privateNames).toContain('party.ABC');
    });

    it('subscribes up next to party.{code} and updates on Party\\UpdatedEvent', async () => {
        const wrapper = mount(PartyPlayer, {
            props: {code: 'ABC', initialState: {now: track(), next: track(), current: null, status: null} as never},
        });
        expect(echo.publicNames).toContain('party.ABC');

        echo.handlers['Party\\UpdatedEvent']({
            now: track(),
            next: track({name: 'Pushed Song'}),
            current: null,
            status: null,
        });
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Pushed Song');
    });
});
