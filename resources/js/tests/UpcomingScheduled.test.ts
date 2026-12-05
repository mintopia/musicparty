import {mount} from '@vue/test-utils';
import {describe, expect, it, vi} from 'vitest';
import Upcoming from '../components/Upcoming.vue';

vi.mock('@ts-pro/vue-eternal-loading', () => ({VueEternalLoading: {template: '<div />'}}));
vi.mock('@inertiajs/vue3', () => ({usePage: () => ({props: {flash: {}, auth: {user: {id: 7}}}})}));
const listeners = vi.hoisted(() => ({}) as Record<string, (payload: unknown) => void>);
vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: () => undefined,
        privateChannel: () => ({listen: (event: string, cb: (payload: unknown) => void) => (listeners[event] = cb)}),
    }),
}));

const song = (id: number, extra: Record<string, unknown> = {}) => ({
    id,
    name: `Song ${id}`,
    artists: [{name: 'A'}],
    album: {name: 'Al', image_url: ''},
    length: 1000,
    score: 1,
    vote: 0,
    user: 'u',
    css_classes: '',
    fallback_name: null,
    created_at: '2030-01-01T00:00:00Z',
    ...extra,
});

describe('Upcoming scheduled time', () => {
    it('shows the scheduled time in the party timezone only for scheduled requests', async () => {
        const wrapper = mount(Upcoming, {
            props: {
                party: 'ABC',
                timezone: 'America/New_York',
                initialState: [song(1, {scheduled_for: '2030-01-02T01:00:00+00:00'}), song(2)],
            },
        });

        await wrapper.vm.$nextTick();
        const labels = wrapper.findAll('[data-test="scheduled-time"]');
        expect(labels).toHaveLength(1);
        expect(labels[0].text()).toMatch(/^Plays at Jan 1.*8:00/);
    });
});

describe('Upcoming decoration', () => {
    it('applies decoration class once and shows displayName for fallback tracks', async () => {
        const wrapper = mount(Upcoming, {
            props: {
                party: 'ABC',
                timezone: 'UTC',
                initialState: [
                    song(1, {
                        user: null,
                        fallback_name: 'Fallback',
                        css_classes: 'old mod-row',
                        decoration: {displayName: 'Mod Name', class: 'mod-row extra'},
                    }),
                    song(2, {user: null, fallback_name: 'Plain', decoration: null}),
                ],
            },
        });

        await wrapper.vm.$nextTick();
        const rows = wrapper.findAll('[data-test="track-row"]');
        expect(rows[0].classes().filter((c) => c === 'mod-row')).toHaveLength(1);
        expect(rows[0].classes()).toEqual(expect.arrayContaining(['old', 'extra']));
        expect(rows[0].text()).toContain('Mod Name');
        expect(rows[0].text()).not.toContain('Fallback');
        expect(rows[1].text()).toContain('Plain');
    });
});

describe('Upcoming guest rows', () => {
    it('uses the shared vote control, marks own requests and credits the fallback playlist', async () => {
        const wrapper = mount(Upcoming, {
            props: {
                party: 'ABC',
                canDownvote: true,
                initialState: [
                    song(1, {user_id: 7, user: 'me'}),
                    song(2, {user: null, user_id: null}),
                    song(3, {user_id: 9}),
                ],
            },
        });

        await wrapper.vm.$nextTick();
        expect(wrapper.findAllComponents({name: 'VoteControl'})).toHaveLength(3);
        expect(wrapper.findAll('[data-test="your-request"]')).toHaveLength(1);
        expect(wrapper.text()).toContain('Requested by you');
        expect(wrapper.text()).toContain('From the party’s fallback playlist');
        expect(wrapper.text()).not.toContain('From fallback playlist');
    });
});

describe('Upcoming layout', () => {
    it('numbers rows, puts the requester on its own line under the artist, and offers search when empty', async () => {
        const wrapper = mount(Upcoming, {props: {party: 'ABC', initialState: [song(1), song(2)]}});

        await wrapper.vm.$nextTick();
        expect(wrapper.findAll('.q-pos').map((n) => n.text())).toEqual(['1', '2']);
        expect(wrapper.get('.q-by').text()).toContain('A');
        expect(wrapper.get('[data-test="requester"]').text()).toBe('Requested by u');
        expect(wrapper.find('[data-test="next-request"]').exists()).toBe(false);

        const empty = mount(Upcoming, {props: {party: 'ABC', initialState: []}});
        await empty.vm.$nextTick();
        expect(empty.find('[data-test="queue-card"]').exists()).toBe(false);
    });
});

describe('Upcoming schedule actions', () => {
    it('gives managers Schedule on rows and opens the schedule dialog from it', async () => {
        const wrapper = mount(Upcoming, {
            props: {party: 'ABC', canManage: true, initialState: [song(1), song(2)]},
        });

        await wrapper.vm.$nextTick();
        expect(wrapper.findAll('[data-test="schedule"]')).toHaveLength(2);
        expect(wrapper.find('[data-test="schedule-sheet"]').exists()).toBe(false);

        await wrapper.findAll('[data-test="schedule"]')[1].trigger('click');
        const dialog = wrapper.get('[data-test="schedule-sheet"]');
        expect(dialog.attributes('aria-label')).toBe('Schedule Song 2');
        expect(dialog.text()).not.toContain('Song 2');
        expect(wrapper.get('[data-test="schedule-summary"]').text()).not.toContain('after');
    });

    it('hides schedule actions from guests', async () => {
        const wrapper = mount(Upcoming, {props: {party: 'ABC', initialState: [song(1)]}});

        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-test="schedule"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="schedule-menu"]').exists()).toBe(false);
    });

    it('lists Change schedule, View request and Remove in the phone menu', async () => {
        const wrapper = mount(Upcoming, {
            props: {
                party: 'ABC',
                canManage: true,
                initialState: [song(1, {scheduled_for: '2030-01-02T01:00:00+00:00'}), song(2)],
            },
        });

        await wrapper.vm.$nextTick();
        await wrapper.findAll('[data-test="actions"]')[0].trigger('click');
        const menu = wrapper.get('[data-test="actions-menu"]');
        expect(menu.findAll('.dropdown-item').map((item) => item.find('span span').text())).toEqual([
            'Change schedule',
            'View request',
            'Remove from queue',
        ]);
        expect(menu.get('[data-test="view-request"]').attributes('href')).toContain('/songs/1');

        await menu.get('[data-test="schedule-menu"]').trigger('click');
        expect(wrapper.find('[data-test="schedule-sheet"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="actions-menu"]').exists()).toBe(false);
    });
});

describe('Upcoming ordering of scheduled requests', () => {
    it('keeps due scheduled requests first by time, and ranks held requests by score', async () => {
        const wrapper = mount(Upcoming, {
            props: {
                party: 'ABC',
                timezone: 'UTC',
                initialState: [
                    song(1, {score: 1, scheduled_for: '2030-01-01T10:00:00+00:00'}),
                    song(2, {score: 1, scheduled_for: '2030-01-01T11:00:00+00:00'}),
                    song(3, {score: 5}),
                    song(4, {score: 2, held: true}),
                    song(5, {score: 3, held: true, scheduled_for: '2030-01-01T09:00:00+00:00'}),
                ],
            },
        });
        await wrapper.vm.$nextTick();

        listeners['UpcomingSong\\UpdatedEvent'](song(2, {score: 9, scheduled_for: '2030-01-01T11:00:00+00:00'}));
        await wrapper.vm.$nextTick();
        listeners['UpcomingSong\\UpdatedEvent'](song(4, {score: 20}));
        await wrapper.vm.$nextTick();

        const names = wrapper.findAll('[data-test="track-row"]').map((row) => /Song (\d)/.exec(row.text())?.[1]);
        expect(names).toEqual(['1', '2', '4', '3', '5']);
    });
});
