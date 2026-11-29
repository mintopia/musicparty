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
    it('shows only the freshness and the refresh button', () => {
        const line = mountRoom({}).get('[data-test="status-line"]');

        expect(line.text()).toBe('Updated live');
        expect(line.find('[data-test="status-refresh"]').exists()).toBe(true);
    });

    it('shows the age when the player is not live', () => {
        const line = mountRoom({connected: null}).get('[data-test="status-line"]');

        expect(line.get('[data-test="status-updated"]').text()).toBe('Updated 8 seconds ago');
    });
});
