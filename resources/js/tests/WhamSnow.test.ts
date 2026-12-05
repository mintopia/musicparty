import {mount} from '@vue/test-utils';
import {afterEach, describe, expect, it, vi} from 'vitest';
import {nextTick} from 'vue';
import WhamSnow from '@/components/WhamSnow.vue';

describe('WhamSnow', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('freezes its drift while scrolled out of view and resumes when it returns', async () => {
        let notify: (entries: Array<Pick<IntersectionObserverEntry, 'isIntersecting'>>) => void = () => undefined;
        const disconnect = vi.fn();
        vi.stubGlobal(
            'IntersectionObserver',
            class {
                constructor(callback: typeof notify) {
                    notify = callback;
                }
                observe = vi.fn();
                disconnect = disconnect;
            },
        );
        const wrapper = mount(WhamSnow, {props: {light: true}});
        expect(wrapper.classes()).not.toContain('is-offscreen');

        notify([{isIntersecting: false}]);
        await nextTick();
        expect(wrapper.classes()).toContain('is-offscreen');

        notify([{isIntersecting: true}]);
        await nextTick();
        expect(wrapper.classes()).not.toContain('is-offscreen');

        wrapper.unmount();
        expect(disconnect).toHaveBeenCalled();
    });

    it('renders without an IntersectionObserver', () => {
        const wrapper = mount(WhamSnow);
        expect(wrapper.find('[data-test="wham-snow"]').exists()).toBe(true);
    });
});
