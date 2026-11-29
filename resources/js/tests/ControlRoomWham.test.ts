import {mount} from '@vue/test-utils';
import {describe, expect, it} from 'vitest';
import ControlRoom from '@/components/Dashboard/ControlRoom.vue';

const mountRoom = (now: Record<string, unknown> | null) =>
    mount(ControlRoom, {
        props: {
            code: 'ABC',
            partyName: 'Party',
            host: 'example.test',
            state: {now} as never,
            control: {
                start: {state: 'ready'},
                playingFrom: {label: ''},
                health: {player: {connected: true}, link: 'connected', polling: 'on'},
            } as never,
            status: {kind: 'playing', tone: 'playing', headline: 'Playing', age: {words: 'just now'}} as never,
            links: {} as never,
            upNext: [],
            total: 0,
            queueUrl: '/queue',
            canControl: true,
            canModerate: true,
        },
        global: {stubs: {PlayerUnit: true, UpNextDeck: true, StartPlaybackPanel: true}},
    });

describe('ControlRoom Whamageddon band', () => {
    it('shows snow and the wham look when the current track is Whamageddon', () => {
        const wrapper = mountRoom({name: 'Last Christmas', css_classes: 'whamageddon', album: {image_url: ''}});

        expect(wrapper.find('[data-test="wham-snow"]').exists()).toBe(true);
        expect(wrapper.find('.now-playing-backdrop').classes()).toContain('is-wham');
    });

    it('has no snow for other tracks or when nothing is playing', () => {
        expect(
            mountRoom({name: 'Hotel California', css_classes: '', album: {image_url: ''}})
                .find('[data-test="wham-snow"]')
                .exists(),
        ).toBe(false);
        expect(mountRoom(null).find('[data-test="wham-snow"]').exists()).toBe(false);
    });
});
