<script setup lang="ts">
defineProps<{summary: string; saving?: boolean}>();
defineEmits<{discard: []}>();
</script>

<template>
    <div class="mp-savebar" role="region" aria-label="Unsaved changes" data-test="save-bar">
        <span class="mp-savebar-summary" aria-live="polite" data-test="save-summary">{{ summary }}</span>
        <div class="mp-savebar-actions">
            <button type="button" class="btn btn-link" :disabled="saving" data-test="discard" @click="$emit('discard')">
                Discard
            </button>
            <button type="submit" class="btn btn-primary" :disabled="saving" data-test="save">Save changes</button>
        </div>
    </div>
</template>
