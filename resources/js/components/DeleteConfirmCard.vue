<script setup lang="ts">
import {Link} from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        cancelHref: string;
        confirmLabel: string;
        cancelLabel?: string;
        disabled?: boolean;
        centered?: boolean;
    }>(),
    {cancelLabel: 'Cancel', disabled: false, centered: true},
);

defineEmits<{submit: []}>();
</script>

<template>
    <form class="card" @submit.prevent="$emit('submit')">
        <div class="card-status-top bg-danger"></div>
        <div class="card-body" :class="{'text-center': centered}">
            <div class="text-center mb-3">
                <i class="icon ti ti-alert-triangle icon-lg text-danger" aria-hidden="true"></i>
            </div>
            <slot />
        </div>
        <div class="card-footer">
            <div class="d-flex align-items-center">
                <Link :href="cancelHref" class="btn btn-link">{{ cancelLabel }}</Link>
                <button type="submit" class="btn btn-danger ms-auto" :disabled="disabled">{{ confirmLabel }}</button>
            </div>
        </div>
    </form>
</template>
