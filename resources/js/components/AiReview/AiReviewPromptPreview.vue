<script setup lang="ts">
import {computed} from 'vue';
import type {PromptPreview} from '@/types';

const props = defineProps<{
    preview: PromptPreview;
    engine: string;
    text: string;
}>();

const sections = computed(() => {
    const editable = props.text.trim();
    const suffix = editable === '' ? '' : props.preview.prefix + editable;

    return (props.preview.drivers[props.engine] ?? []).map((section) => ({
        ...section,
        compiled: section.instructions + suffix,
        options: section.options.map((option) => `- ${option.key}: ${option.label}`).join('\n'),
    }));
});
</script>

<template>
    <details class="ai-preview" data-test="prompt-preview">
        <summary>
            <i class="ti ti-chevron-down" aria-hidden="true"></i>
            <strong>Prompt preview</strong>
            <span class="ai-advanced-hint">What the model receives, without the request and party data</span>
        </summary>
        <div v-for="section in sections" :key="section.title" class="ai-preview-section" data-test="preview-section">
            <div class="ai-preview-title" data-test="preview-title">{{ section.title }}</div>
            <pre class="ai-preview-text" data-test="preview-text">{{ section.compiled }}</pre>
            <template v-if="section.options !== ''">
                <div class="ai-preview-title" data-test="preview-options-title">Options</div>
                <pre class="ai-preview-text" data-test="preview-options">{{ section.options }}</pre>
            </template>
        </div>
    </details>
</template>
