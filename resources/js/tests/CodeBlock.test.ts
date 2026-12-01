import {mount} from '@vue/test-utils';
import {describe, expect, it} from 'vitest';
import CodeBlock from '@/components/CodeBlock.vue';

describe('CodeBlock', () => {
    it('highlights JSON and keeps untrusted text escaped', () => {
        const text = JSON.stringify({title: '<img src=x onerror=alert(1)>', explicit: false}, null, 2);
        const wrapper = mount(CodeBlock, {props: {title: 'Request body', text, language: 'json'}});
        const code = wrapper.get('[data-test="code-highlighted"]');

        expect(code.find('.token.property').exists()).toBe(true);
        expect(code.find('.token.boolean').exists()).toBe(true);
        expect(code.find('img').exists()).toBe(false);
        expect(code.element.textContent).toBe(text);
    });

    it('shows plain text without highlighting when no language is given', () => {
        const wrapper = mount(CodeBlock, {props: {title: 'System message', text: 'You review <b>songs</b>'}});

        expect(wrapper.find('[data-test="code-highlighted"]').exists()).toBe(false);
        expect(wrapper.get('code').text()).toBe('You review <b>songs</b>');
    });
});
