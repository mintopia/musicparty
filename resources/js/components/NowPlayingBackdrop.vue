<script setup lang="ts">
import {computed} from 'vue';
import WhamSnow from '@/components/WhamSnow.vue';

const props = defineProps<{image?: string | null; wham?: boolean; crossfade?: boolean}>();

const cssUrl = (value: string): string => `url("${value.replace(/["\\]/g, '\\$&')}")`;
const imageVar = computed(() => (props.image ? cssUrl(props.image) : 'none'));
</script>

<template>
    <div
        class="now-playing-backdrop"
        :class="{'is-wham': wham, 'is-crossfade': crossfade}"
        :style="{'--np-image': imageVar}"
    >
        <div class="np-art" aria-hidden="true">
            <Transition name="np-fade">
                <div :key="image ?? ''" class="np-layer" :style="{'--np-image': imageVar}"></div>
            </Transition>
        </div>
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

.np-art {
    position: absolute;
    inset: -40px;
    z-index: -2;
    opacity: 0.55;
}

.np-layer {
    position: absolute;
    inset: 0;
    background: var(--np-image, var(--mp-art-wash)) center / cover no-repeat;
    filter: blur(36px) saturate(1.2);
}

.is-crossfade .np-fade-enter-active,
.is-crossfade .np-fade-leave-active {
    transition: opacity 600ms ease-in-out;
}

.is-crossfade .np-fade-leave-to {
    opacity: 1;
}

.is-crossfade .np-fade-enter-from {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    .is-crossfade .np-fade-enter-active,
    .is-crossfade .np-fade-leave-active {
        transition-duration: 150ms;
    }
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

.now-playing-backdrop.is-wham .np-art,
.now-playing-backdrop.is-wham::after {
    display: none;
}
</style>
