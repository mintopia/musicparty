<script setup lang="ts">
import {computed} from 'vue';
import snow from '@/../img/snow.svg';
import snowTv from '@/../img/snow-tv.svg';

const props = defineProps<{image?: string | null; wham?: boolean}>();

const cssUrl = (value: string): string => `url("${value.replace(/["\\]/g, '\\$&')}")`;
const imageVar = computed(() => (props.image ? cssUrl(props.image) : 'none'));
const snowVar = cssUrl(snow);
const snowTvVar = cssUrl(snowTv);
</script>

<template>
    <div
        class="now-playing-backdrop"
        :class="{'is-wham': wham}"
        :style="{'--np-image': imageVar, '--wham-snow': snowVar, '--wham-snow-tv': snowTvVar}"
    >
        <div v-if="wham" class="wham-snow" aria-hidden="true" data-test="wham-snow"><i></i><i></i><i></i></div>
        <slot />
    </div>
</template>

<style scoped>
.now-playing-backdrop {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    background-color: #16181d;
    color: #fff;
}

.now-playing-backdrop::before {
    content: '';
    position: absolute;
    inset: -40px;
    z-index: -2;
    background: var(--np-image) center / cover no-repeat;
    filter: blur(36px) saturate(1.2);
    opacity: 0.55;
}

.now-playing-backdrop::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: -1;
    background: linear-gradient(rgba(10, 10, 14, 0.55), rgba(10, 10, 14, 0.8));
}

.now-playing-backdrop.is-wham {
    background: linear-gradient(180deg, var(--wham-from), var(--wham-to) 70%, #8e0f23);
}

.now-playing-backdrop.is-wham::before,
.now-playing-backdrop.is-wham::after {
    display: none;
}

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
