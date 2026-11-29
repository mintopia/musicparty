import {mount} from '@vue/test-utils';
import {describe, expect, it} from 'vitest';
import ControlRoom from '@/components/Dashboard/ControlRoom.vue';

interface Options {
    tone?: string;
    headline?: string;
    connected?: boolean | null;
    link?: string;
    polling?: string;
    words?: string;
    kind?: string;
}

const mountRoom = (options: Options) =>
    mount(ControlRoom, {
        props: {
            code: 'ABC',
            partyName: 'Party',
            host: 'example.test',
            state: {now: null} as never,
            control: {
                start: {state: 'ready'},
                playingFrom: {label: ''},
                health: {
                    player: {connected: options.connected === undefined ? true : options.connected},
                    link: options.link ?? 'connected',
                    polling: options.polling ?? 'on',
                },
            } as never,
            status: {
                kind: options.kind ?? 'playing',
                tone: options.tone ?? 'playing',
                headline: options.headline ?? 'Playing',
                age: {words: options.words ?? '8 seconds ago'},
            } as never,
            links: {} as never,
            upNext: [],
            total: 0,
            queueUrl: '/queue',
            canControl: true,
            canModerate: true,
        },
        global: {stubs: {PlayerUnit: true, UpNextDeck: true, StartPlaybackPanel: true}},
    });

describe('ControlRoom status line', () => {
    it('reads state, freshness, Spotify link and polling in one line', () => {
        const line = mountRoom({}).get('[data-test="status-line"]');

        expect(line.text()).toBe('PlayingUpdated liveSpotify connectedPolling on');
        expect(line.get('.mini-dot').classes()).toContain('is-success');
    });

    it.each([
        ['paused', 'Paused', 'is-warning'],
        ['stale', 'Player stale', 'is-danger'],
        ['error', 'Re-link needed', 'is-danger'],
        ['idle', 'Nothing playing', 'is-secondary'],
    ])('colours the dot for the %s tone', (tone, headline, expected) => {
        const line = mountRoom({tone, headline}).get('[data-test="status-line"]');

        expect(line.get('.mini-dot').classes()).toContain(expected);
        expect(line.get('[data-test="status-state"]').text()).toBe(headline);
    });

    it('shows the age when the player is not live and flags a link that needs renewing', () => {
        const line = mountRoom({connected: null, link: 'relink_required', polling: 'backup'}).get(
            '[data-test="status-line"]',
        );

        expect(line.get('[data-test="status-updated"]').text()).toBe('Updated 8 seconds ago');
        expect(line.get('[data-test="status-link"]').text()).toBe('Re-link needed');
        expect(line.get('[data-test="status-polling"]').text()).toBe('Polling backup');
    });
});
