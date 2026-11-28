import {mount} from '@vue/test-utils';
import {describe, expect, it} from 'vitest';
import UserAvatar from '@/components/UserAvatar.vue';

describe('UserAvatar', () => {
    it('shows the avatar URL as a lazy, referrer-free image', () => {
        const img = mount(UserAvatar, {props: {name: 'Jess', src: 'https://img.test/a.png', size: 'sm'}}).get('img');

        expect(img.attributes()).toMatchObject({
            src: 'https://img.test/a.png',
            alt: '',
            loading: 'lazy',
            referrerpolicy: 'no-referrer',
        });
    });

    it('falls back to initials without a URL', () => {
        const wrapper = mount(UserAvatar, {props: {name: 'jess', src: null}});

        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.text()).toBe('JE');
    });

    it('falls back to initials when the image fails to load and retries for a new URL', async () => {
        const wrapper = mount(UserAvatar, {props: {name: 'Jess', src: 'https://img.test/broken.png'}});

        await wrapper.get('img').trigger('error');
        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.text()).toBe('JE');

        await wrapper.setProps({src: 'https://img.test/ok.png'});
        expect(wrapper.get('img').attributes('src')).toBe('https://img.test/ok.png');
    });

    it('applies size and circle classes and one initial at xs', () => {
        const wrapper = mount(UserAvatar, {props: {name: 'Jess', size: 'xs', circle: true}});

        expect(wrapper.classes()).toEqual(expect.arrayContaining(['avatar', 'avatar-xs', 'rounded-circle']));
        expect(wrapper.text()).toBe('J');
    });
});
