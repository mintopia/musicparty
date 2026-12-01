<script setup lang="ts">
import {computed, ref, watch} from 'vue';

const props = defineProps<{
    name: string;
    src?: string | null;
    size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
    circle?: boolean;
}>();

const failed = ref(false);

watch(
    () => props.src,
    () => {
        failed.value = false;
    },
);

const showImage = computed(() => Boolean(props.src) && !failed.value);
const initials = computed(() =>
    props.name
        .trim()
        .slice(0, props.size === 'xs' ? 1 : 2)
        .toUpperCase(),
);
const sizeClass = computed(() => (props.size ? `avatar-${props.size}` : null));
</script>

<template>
    <span class="avatar" :class="[sizeClass, {'rounded-circle': circle}]" aria-hidden="true" data-test="user-avatar">
        <img
            v-if="showImage"
            :src="src!"
            alt=""
            loading="lazy"
            referrerpolicy="no-referrer"
            class="w-100 h-100"
            style="object-fit: cover; border-radius: inherit"
            @error="failed = true"
        />
        <template v-else>{{ initials }}</template>
    </span>
</template>
