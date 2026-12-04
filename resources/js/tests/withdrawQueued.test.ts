import {flushPromises, mount} from '@vue/test-utils';
import {beforeEach, describe, expect, it, vi} from 'vitest';
import {useTrackVoting} from '@/composables/useTrackVoting';
import Album from '@/pages/Parties/Album.vue';
import Artist from '@/pages/Parties/Artist.vue';
import type {LegacyPartyState, TrackAnnotation} from '@/types';

const mocks = vi.hoisted(() => ({delete: vi.fn(), reload: vi.fn()}));

vi.mock('axios', () => ({
    default: {
        delete: mocks.delete,
        request: vi.fn(),
        isAxiosError: (error: {response?: unknown}) => 'response' in error,
    },
}));
vi.mock('@inertiajs/vue3', () => ({
    Head: {render: () => null},
    Link: {props: ['href'], template: '<a :href="href"><slot /></a>'},
    router: {get: vi.fn(), reload: mocks.reload},
    usePage: () => ({props: {flash: {}, auth: {user: {id: 7}}}}),
}));
vi.mock('@/layouts/AppLayout.vue', () => ({
    default: {template: '<div><slot name="breadcrumbs" /><slot name="header" /><slot /></div>'},
}));
vi.mock('@/composables/useEcho', () => ({
    useEcho: () => ({
        onReconnect: () => undefined,
        trackConnection: () => ({value: true}),
        privateChannel: () => ({listen: () => undefined}),
        publicChannel: () => ({listen: () => undefined}),
    }),
}));

const track = (queue: Partial<TrackAnnotation['queue']>, extra: Partial<TrackAnnotation> = {}): TrackAnnotation => ({
    provider_id: 'spotify',
    id: 't1',
    name: 'Song',
    duration_ms: 1000,
    explicit: false,
    external_url: null,
    provider_name: 'Spotify',
    album: {id: 'a', name: 'Album', image_url: null},
    artists: [{id: 'x', name: 'Artist'}],
    queue: {in_queue: true, upcoming_id: 4, score: 1, vote: 1, requested_by: 'me', requested_by_you: true, ...queue},
    eligibility: {allowed: true, outcome: 'allow', reason: null},
    ...extra,
});

describe('useTrackVoting.withdraw', () => {
    beforeEach(() => {
        mocks.delete.mockReset();
        mocks.reload.mockReset();
    });

    it('deletes a queued request through the API destroy route and reloads', async () => {
        mocks.delete.mockResolvedValue({});
        const {withdraw} = useTrackVoting('ABC', 'tracks');

        await withdraw(track({}));

        expect(mocks.delete).toHaveBeenCalledWith('/api/v1/parties/ABC/upcomingsongs/4');
        expect(mocks.reload).toHaveBeenCalledWith({only: ['tracks']});
    });

    it('keeps the flagged withdraw route for requests awaiting approval', async () => {
        mocks.delete.mockResolvedValue({});
        const {withdraw} = useTrackVoting('ABC', 'tracks');

        await withdraw(track({}, {awaiting_approval: true}));
        await withdraw(track({upcoming_id: null}, {flagged_request_id: 9}));

        expect(mocks.delete).toHaveBeenNthCalledWith(1, '/parties/ABC/requests/4/flag');
        expect(mocks.delete).toHaveBeenNthCalledWith(2, '/parties/ABC/requests/9/flag');
    });

    it('shows the server message on refusal, else the generic one', async () => {
        const {withdraw, message} = useTrackVoting('ABC', 'tracks');

        mocks.delete.mockRejectedValueOnce({response: {status: 409, data: {message: 'Someone voted on it.'}}});
        await withdraw(track({}));
        expect(message.value).toBe('Someone voted on it.');

        mocks.delete.mockRejectedValueOnce(new Error('network'));
        await withdraw(track({}));
        expect(message.value).toBe('This request could not be withdrawn.');
        expect(mocks.reload).not.toHaveBeenCalled();
    });
});

const idle: LegacyPartyState = {now: null, next: null, current: null, status: null};
const party = {code: 'ABCD', name: 'Party', downvotes: false, canManage: false};
const paginator = (data: TrackAnnotation[]) => ({
    data,
    current_page: 1,
    last_page: 1,
    prev_page_url: null,
    next_page_url: null,
    links: [],
});

describe('Album and Artist withdraw', () => {
    beforeEach(() => {
        mocks.delete.mockReset();
        mocks.delete.mockResolvedValue({});
    });

    it('withdraws from the album page', async () => {
        const wrapper = mount(Album, {
            props: {
                party,
                query: null,
                album: {id: 'alb', name: 'Arrival', image_url: null, artists: [], release_year: null, track_count: 1},
                tracks: paginator([track({})]),
                retry: false,
                playerState: idle,
            },
        });

        await wrapper.get('[data-test="withdraw-queued"]').trigger('click');
        await flushPromises();

        expect(mocks.delete).toHaveBeenCalledWith('/api/v1/parties/ABCD/upcomingsongs/4');
    });

    it('withdraws from the artist page', async () => {
        const wrapper = mount(Artist, {
            props: {
                party,
                query: null,
                artist: {id: 'x', name: 'Artist', image_url: null},
                tracks: paginator([track({})]),
                albums: null,
                retry: false,
                playerState: idle,
            },
        });

        await wrapper.get('[data-test="withdraw-queued"]').trigger('click');
        await flushPromises();

        expect(mocks.delete).toHaveBeenCalledWith('/api/v1/parties/ABCD/upcomingsongs/4');
    });
});
