import {mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {defineComponent, h, ref} from 'vue';
import Flagged from '@/pages/Parties/Flagged.vue';
import Search from '@/pages/Parties/Search.vue';
import type {LegacyPartyState, SearchOverviewResults} from '@/types';

const inertia = vi.hoisted(() => ({get: vi.fn(), reload: vi.fn()}));
const echo = vi.hoisted(() => ({
    handlers: {} as Record<string, (payload: unknown) => void>,
    reconnects: [] as Array<() => void>,
    channels: [] as string[],
}));

vi.mock('@inertiajs/vue3', () => ({
    Head: {render: () => null},
    Deferred: {template: '<div><slot /></div>'},
    Link: {props: ['href'], template: '<a :href="href"><slot /></a>'},
    router: inertia,
    usePage: () => ({props: {flash: {}, reverb: {key: 'k'}, auth: {user: {id: 7}}}}),
}));

vi.mock('@/layouts/AppLayout.vue', async () => {
    const {useRejectionNotice: notice} = await import('@/composables/useRejectionNotice');

    return {
        default: defineComponent({
            setup(_props, {slots}) {
                const {notice: text} = notice();

                return () =>
                    h('div', [
                        text.value ? h('p', {'data-test': 'rejection-notice'}, text.value) : null,
                        slots.default?.(),
                    ]);
            },
        }),
    };
});

vi.mock('@/composables/useEcho', () => ({
    useEcho: () => {
        const channel = (name: string) => ({
            listen: (event: string, cb: (payload: unknown) => void) => {
                echo.handlers[`${name}:${event}`] = cb;
            },
            stopListening: () => undefined,
        });

        return {
            onReconnect: (cb: () => void) => echo.reconnects.push(cb),
            trackConnection: () => ref(true),
            privateChannel: (name: string) => {
                echo.channels.push(name);

                return channel(name);
            },
            publicChannel: (name: string) => channel(name),
        };
    },
}));

vi.mock('@/routes', () => ({home: () => ({url: '/'})}));

const party = {code: 'ABCD', name: 'Party', downvotes: false, canManage: false};
const playerState: LegacyPartyState = {now: null, next: null, current: null, status: null};
const results: SearchOverviewResults = {
    view: 'overview',
    top: null,
    tracks: [],
    albums: [],
    artists: [],
    empty: false,
    weak: false,
};
const rejection = {id: 1, track: {name: 'Wannabe'}, message: 'Not a party song', party: 'ABCD'};

describe('rejection notice', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        echo.handlers = {};
        echo.reconnects = [];
        echo.channels = [];
        inertia.reload.mockReset();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('shows the rejection on a page other than Search', async () => {
        const wrapper = mount(Flagged, {
            props: {party, playerState, flagged: [], moderationTabs: {flaggedCount: 0, aiReviewEnabled: false}},
        });

        echo.handlers['user.7:FlaggedRequestRejected'](rejection);
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="rejection-notice"]').text()).toBe(
            'Your request for Wannabe was rejected: Not a party song',
        );
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('shows it once on Search and still refreshes the results', async () => {
        const wrapper = mount(Search, {props: {party, params: {query: 'q', perPage: 10}, results, playerState}});

        echo.handlers['user.7:FlaggedRequestRejected'](rejection);
        await wrapper.vm.$nextTick();

        expect(wrapper.findAll('[data-test="rejection-notice"]')).toHaveLength(1);
        expect(wrapper.find('[data-test="message"] .toast').exists()).toBe(false);
        expect(inertia.reload).toHaveBeenCalledWith({only: ['results']});
    });

    it('clears the notice after five seconds', async () => {
        const wrapper = mount(Flagged, {
            props: {party, playerState, flagged: [], moderationTabs: {flaggedCount: 0, aiReviewEnabled: false}},
        });

        echo.handlers['user.7:FlaggedRequestRejected'](rejection);
        await wrapper.vm.$nextTick();
        vi.advanceTimersByTime(5000);
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="rejection-notice"]').exists()).toBe(false);
    });

    it('reloads the flagged list after a reconnect', () => {
        mount(Flagged, {
            props: {party, playerState, flagged: [], moderationTabs: {flaggedCount: 0, aiReviewEnabled: false}},
        });

        echo.reconnects.forEach((cb) => cb());

        expect(inertia.reload).toHaveBeenCalledWith({only: ['flagged']});
    });
});
