<script setup lang="ts">
import {onBeforeUnmount, onMounted, ref} from 'vue';
import snow from '@/../img/snow.svg';
import snowTv from '@/../img/snow-tv.svg';

defineProps<{light?: boolean}>();

const root = ref<HTMLElement | null>(null);
const offscreen = ref(false);
let observer: IntersectionObserver | null = null;

// Compositor animations keep their large layers alive even when scrolled away, so freeze them off-screen.
onMounted(() => {
    if (root.value === null || typeof IntersectionObserver === 'undefined') {
        return;
    }
    observer = new IntersectionObserver((entries) => {
        offscreen.value = !(entries.at(-1)?.isIntersecting ?? true);
    });
    observer.observe(root.value);
});
onBeforeUnmount(() => observer?.disconnect());

const cssUrl = (value: string): string => `url("${value.replace(/["\\]/g, '\\$&')}")`;
const style = {'--wham-snow': cssUrl(snow), '--wham-snow-tv': cssUrl(snowTv)};
</script>

<template>
    <div
        ref="root"
        class="wham-snow"
        :class="{'is-light': light, 'is-offscreen': offscreen}"
        :style="style"
        aria-hidden="true"
        data-test="wham-snow"
    >
        <i></i><i></i><i v-if="!light"></i>
    </div>
</template>

<style scoped>
.wham-snow {
    position: absolute;
    inset: 0;
    z-index: -1;
    overflow: hidden;
    pointer-events: none;
}

.wham-snow i {
    position: absolute;
    inset: calc(-1 * var(--t)) 0 0;
    background: var(--wham-snow) var(--x, 0) 0 / var(--t) var(--t) repeat;
    opacity: var(--o);
    animation: wham-drift var(--d) linear infinite;
}

.wham-snow.is-offscreen i {
    animation-play-state: paused;
}

.wham-snow i:nth-child(1) {
    --t: 420px;
    --d: 70s;
    --o: 0.5;
}

.wham-snow i:nth-child(2) {
    --t: 300px;
    --d: 48s;
    --o: 0.8;
    --x: 137px;
}

.wham-snow i:nth-child(3) {
    --t: 210px;
    --d: 32s;
    --o: 1;
    --x: 61px;
}

.wham-snow.is-light {
    border-radius: inherit;
}

.wham-snow.is-light i:nth-child(1) {
    --t: 260px;
    --d: 90s;
    --o: 0.3;
}

.wham-snow.is-light i:nth-child(2) {
    --t: 180px;
    --d: 64s;
    --o: 0.4;
    --x: 83px;
}

.tv.is-wham .wham-snow i {
    background-image: var(--wham-snow-tv);
}

.tv.is-wham .wham-snow i:nth-child(1) {
    --t: 1330px;
    --d: 106s;
}

.tv.is-wham .wham-snow i:nth-child(2) {
    --t: 1030px;
    --d: 82s;
    --x: 411px;
}

.tv.is-wham .wham-snow i:nth-child(3) {
    --t: 850px;
    --d: 65s;
    --o: 0.7;
    --x: 697px;
}

@keyframes wham-drift {
    to {
        transform: translateY(var(--t));
    }
}

@media (prefers-reduced-motion: reduce) {
    .wham-snow i {
        animation: none;
    }
}
</style>
