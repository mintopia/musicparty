import {mount} from '@vue/test-utils';
import {describe, expect, it, vi} from 'vitest';
import SiteLegalLinks from '@/components/SiteLegalLinks.vue';

const state = vi.hoisted(() => ({site: {terms: null, privacyPolicy: null} as Record<string, string | null>}));

vi.mock('@inertiajs/vue3', () => ({usePage: () => ({props: {site: state.site}})}));

describe('SiteLegalLinks', () => {
    it('renders both links with a separator when both are set', () => {
        state.site = {terms: 'https://example.test/terms', privacyPolicy: 'https://example.test/privacy'};
        const wrapper = mount(SiteLegalLinks);
        const links = wrapper.findAll('a');
        expect(links.map((link) => link.attributes('href'))).toEqual([
            'https://example.test/terms',
            'https://example.test/privacy',
        ]);
        expect(
            links.every((link) => link.attributes('target') === '_blank' && link.attributes('rel') === 'noopener'),
        ).toBe(true);
        expect(wrapper.text()).toBe('Terms and Conditions · Privacy Policy');
    });

    it('renders a single link without a separator', () => {
        state.site = {terms: null, privacyPolicy: 'https://example.test/privacy'};
        const wrapper = mount(SiteLegalLinks);
        expect(wrapper.text()).toBe('Privacy Policy');
    });

    it('renders nothing when neither is set', () => {
        state.site = {terms: null, privacyPolicy: null};
        expect(mount(SiteLegalLinks).find('p').exists()).toBe(false);
    });
});
