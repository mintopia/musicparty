<script setup lang="ts">
import {computed} from 'vue';
import {highlightText, languages} from 'prism-code-editor/prism';
import 'prism-code-editor/prism/languages/json';
import CopyButton from '@/components/CopyButton.vue';

const props = defineProps<{title: string; text: string; language?: 'json'}>();

const highlighted = computed(() =>
    props.language === undefined ? null : highlightText(props.text, languages[props.language]),
);
</script>

<template>
    <section class="code-block" data-test="code-block">
        <div class="d-flex align-items-center justify-content-between mb-1">
            <h3 class="m-0 fs-5">{{ title }}</h3>
            <CopyButton :value="text" :label="`Copy ${title.toLowerCase()}`" />
        </div>
        <!-- eslint-disable vue/no-v-html -->
        <pre
            v-if="highlighted !== null"
            class="code-block-text border rounded p-3 mb-0"
            data-test="code-highlighted"
            v-html="highlighted"
        ></pre>
        <!-- eslint-enable vue/no-v-html -->
        <pre v-else class="code-block-text border rounded p-3 mb-0"><code>{{ text }}</code></pre>
    </section>
</template>

<style scoped>
.code-block-text {
    max-height: 22rem;
    overflow: auto;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-size: 0.8125rem;
    color: var(--tblr-body-color);
    background: var(--tblr-bg-surface-secondary);
    border-color: var(--tblr-border-color);
}

.code-block-text :deep(.token.property) {
    color: var(--tblr-azure);
}

.code-block-text :deep(.token.string) {
    color: var(--tblr-green);
}

.code-block-text :deep(.token.number) {
    color: var(--tblr-orange);
}

.code-block-text :deep(.token.boolean),
.code-block-text :deep(.token.null) {
    color: var(--tblr-purple);
}

.code-block-text :deep(.token.punctuation),
.code-block-text :deep(.token.operator) {
    color: var(--tblr-secondary);
}
</style>
