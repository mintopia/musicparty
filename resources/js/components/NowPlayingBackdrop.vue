<script setup lang="ts">
import {computed} from 'vue';
import WhamSnow from '@/components/WhamSnow.vue';

const props = defineProps<{image?: string | null; wham?: boolean}>();

const cssUrl = (value: string): string => `url("${value.replace(/["\\]/g, '\\$&')}")`;
const imageVar = computed(() => (props.image ? cssUrl(props.image) : 'none'));
</script>

<template>
    <div class="now-playing-backdrop" :class="{'is-wham': wham}" :style="{'--np-image': imageVar}">
        <WhamSnow v-if="wham" />
        <slot />
    </div>
</template>

<style scoped>
.now-playing-backdrop {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    background-color: var(--mp-stage-bg);
    color: var(--mp-stage-text);
}

.now-playing-backdrop::before {
    content: '';
    position: absolute;
    inset: -40px;
    z-index: -2;
    background: var(--np-image, var(--mp-art-wash)) center / cover no-repeat;
    filter: blur(36px) saturate(1.2);
    opacity: 0.55;
}

.now-playing-backdrop::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: -1;
    background: var(--mp-stage-veil);
}

.now-playing-backdrop.is-wham {
    background: linear-gradient(180deg, var(--wham-from), var(--wham-to) 70%, #8e0f23);
}

.now-playing-backdrop.is-wham::before,
.now-playing-backdrop.is-wham::after {
    display: none;
}
</style>
