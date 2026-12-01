<script setup lang="ts">
import {computed} from 'vue';
import CodeBlock from '@/components/CodeBlock.vue';
import {prettyJson, requestBlocks} from '@/lib/aiReviews';
import type {AiReviewDetail} from '@/types';

const props = defineProps<{review: AiReviewDetail}>();

const requestParts = computed(() => requestBlocks(props.review.request));
</script>

<template>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Request and response</h2></div>
        <div class="card-body">
            <details class="raw" data-test="raw-request">
                <summary>Request payload</summary>
                <div class="d-flex flex-column gap-3 mt-2">
                    <CodeBlock
                        v-for="block in requestParts"
                        :key="block.key"
                        :title="block.title"
                        :text="block.text"
                        :language="block.language"
                    />
                </div>
            </details>
            <details v-if="review.response" class="raw" data-test="raw-response">
                <summary>Raw response</summary>
                <div class="mt-2">
                    <CodeBlock title="Raw response" :text="prettyJson(review.response)" language="json" />
                </div>
            </details>
        </div>
    </div>
</template>

<style scoped>
.raw > summary {
    cursor: pointer;
    min-height: 44px;
    display: flex;
    align-items: center;
    list-style: none;
}

.raw > summary::before {
    content: '';
    width: 0.45rem;
    height: 0.45rem;
    margin-inline-end: var(--mp-space-3);
    border: solid currentcolor;
    border-width: 0 2px 2px 0;
    transform: rotate(-45deg);
    transition: transform 0.15s;
}

.raw[open] > summary::before {
    transform: rotate(45deg);
}
</style>
