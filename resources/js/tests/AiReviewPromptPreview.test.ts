import {mount} from '@vue/test-utils';
import {describe, expect, it} from 'vitest';
import AiReviewPromptPreview from '@/components/AiReview/AiReviewPromptPreview.vue';
import type {PromptPreview} from '@/types';

const preview: PromptPreview = {
    prefix: '\n\nParty instructions:\n',
    drivers: {
        'decision-model': [
            {title: 'suitability', instructions: 'Score stem.', options: [{key: '0', label: 'Worst'}]},
            {title: 'criterion', instructions: 'Criterion stem.', options: [{key: 'troll', label: 'A troll'}]},
        ],
        'openai-compatible': [{title: 'System prompt', instructions: 'System stem.', options: []}],
    },
};

function mountPreview(engine: string, text: string) {
    return mount(AiReviewPromptPreview, {props: {preview, engine, text}});
}

describe('AiReviewPromptPreview', () => {
    it('shows both decision-model questions with the editable text and their options', () => {
        const wrapper = mountPreview('decision-model', 'Only 80s hits');

        expect(wrapper.findAll('[data-test="preview-title"]').map((t) => t.text())).toEqual([
            'suitability',
            'criterion',
        ]);
        const texts = wrapper.findAll('[data-test="preview-text"]').map((t) => t.element.textContent);
        expect(texts).toEqual([
            'Score stem.\n\nParty instructions:\nOnly 80s hits',
            'Criterion stem.\n\nParty instructions:\nOnly 80s hits',
        ]);
        expect(wrapper.findAll('[data-test="preview-options"]').map((o) => o.element.textContent)).toEqual([
            '- 0: Worst',
            '- troll: A troll',
        ]);
        expect(wrapper.find('ul').exists()).toBe(false);
    });

    it('updates as the text changes and appends nothing when it is empty', async () => {
        const wrapper = mountPreview('openai-compatible', 'First');
        expect(wrapper.get('[data-test="preview-text"]').element.textContent).toBe(
            'System stem.\n\nParty instructions:\nFirst',
        );

        await wrapper.setProps({text: 'Second'});
        expect(wrapper.get('[data-test="preview-text"]').element.textContent).toContain('Second');

        await wrapper.setProps({text: '  \n '});
        expect(wrapper.get('[data-test="preview-text"]').element.textContent).toBe('System stem.');
    });

    it('switches the preview when the driver changes', async () => {
        const wrapper = mountPreview('decision-model', 'Rule');
        expect(wrapper.findAll('[data-test="preview-section"]')).toHaveLength(2);

        await wrapper.setProps({engine: 'openai-compatible'});

        expect(wrapper.findAll('[data-test="preview-section"]')).toHaveLength(1);
        expect(wrapper.get('[data-test="preview-title"]').text()).toBe('System prompt');
        expect(wrapper.find('[data-test="preview-options"]').exists()).toBe(false);
    });
});
