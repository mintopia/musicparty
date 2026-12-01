<script setup lang="ts">
import {computed, onMounted, ref, watch} from 'vue';
import {canAnimate, motionEnabled, ROLL_SPRING, springEasing} from '@/lib/springFlip';

const props = defineProps<{value: number}>();

const CELLS = 30;
const stack = ref<HTMLElement | null>(null);
const rolling = ref(canAnimate());
const text = computed(() => String(props.value));
const translate = (index: number): string => `translateY(${((-index * 100) / CELLS).toFixed(4)}%)`;

function makeColumn(digit: number): HTMLElement {
    const wrap = document.createElement('span');
    wrap.className = 'odo-d';
    const column = document.createElement('span');
    column.className = 'odo-col';
    for (let cell = 0; cell < CELLS; cell++) {
        const item = document.createElement('i');
        item.dataset.d = String(cell % 10);
        column.append(item);
    }
    column.dataset.idx = String(10 + digit);
    column.style.transform = translate(10 + digit);
    wrap.append(column);

    return wrap;
}

function build(value: number): void {
    const root = stack.value;
    if (root === null) {
        return;
    }
    root.textContent = '';
    const sign = document.createElement('span');
    sign.className = 'odo-sign';
    sign.textContent = value < 0 ? '−' : '';
    root.append(sign);
    for (const digit of String(Math.abs(value))) {
        root.append(makeColumn(Number(digit)));
    }
}

function visibleIndex(column: HTMLElement, logical: number): number {
    const cell = column.getBoundingClientRect().height / CELLS;
    if (typeof DOMMatrixReadOnly === 'undefined' || !(cell > 0)) {
        return logical;
    }
    const shown = -new DOMMatrixReadOnly(getComputedStyle(column).transform).m42 / cell;

    return Number.isFinite(shown) ? shown : logical;
}

function roll(next: number, previous: number): void {
    const root = stack.value;
    if (root === null) {
        return;
    }
    const digits = String(Math.abs(next)).split('').map(Number);
    const sign = root.firstElementChild as HTMLElement;
    sign.textContent = next < 0 ? '−' : '';
    let columns = Array.from(root.querySelectorAll<HTMLElement>('.odo-col'));
    while (columns.length < digits.length) {
        sign.after(makeColumn(digits[digits.length - columns.length - 1]));
        columns = Array.from(root.querySelectorAll<HTMLElement>('.odo-col'));
    }
    while (columns.length > digits.length) {
        columns[0].parentElement?.remove();
        columns.shift();
    }
    const animate = motionEnabled();
    const direction = next >= previous ? 1 : -1;
    columns.forEach((column, position) => {
        const digit = digits[position];
        const logical = Math.round(Number(column.dataset.idx));
        const current = ((logical % 10) + 10) % 10;
        const steps = direction > 0 ? (digit - current + 10) % 10 : -((current - digit + 10) % 10);
        if (steps === 0) {
            return;
        }
        let from = visibleIndex(column, logical);
        let to = logical + steps;
        while (to < 8) {
            to += 10;
            from += 10;
        }
        while (to > 21) {
            to -= 10;
            from -= 10;
        }
        column.dataset.idx = String(to);
        column.style.transform = translate(to);
        column.getAnimations().forEach((animation) => animation.cancel());
        if (animate) {
            column.animate([{transform: translate(from)}, {transform: translate(to)}], {
                duration: ROLL_SPRING.durationMs,
                easing: springEasing(ROLL_SPRING),
            });
        }
    });
}

onMounted(() => build(props.value));

watch(
    () => props.value,
    (next, previous) => {
        if (rolling.value) {
            roll(next, previous);
        }
    },
);
</script>

<template>
    <span class="rolling-number" :class="{'is-rolling': rolling}">
        <template v-if="rolling">
            <span class="odo-size" aria-hidden="true" :data-v="text"></span>
            <span ref="stack" class="odo" aria-hidden="true"></span>
            <span class="odo-sr">{{ text }}</span>
        </template>
        <template v-else>{{ text }}</template>
    </span>
</template>

<style>
.rolling-number {
    font-variant-numeric: tabular-nums;
}

.rolling-number.is-rolling {
    position: relative;
    display: grid;
    justify-items: center;
}

.rolling-number .odo-size {
    grid-area: 1 / 1;
    visibility: hidden;
}

.rolling-number .odo-size::before {
    content: attr(data-v);
}

.rolling-number .odo {
    grid-area: 1 / 1;
    display: flex;
    block-size: 1lh;
    overflow: hidden;
}

.rolling-number .odo-d {
    display: block;
    block-size: 1lh;
    overflow: hidden;
}

.rolling-number .odo-col {
    display: block;
}

.rolling-number .odo-col > i::before {
    content: attr(data-d);
}

.rolling-number .odo-col > i {
    display: block;
    block-size: 1lh;
    font-style: normal;
    text-align: center;
}

.rolling-number .odo-sr {
    position: absolute;
    inline-size: 1px;
    block-size: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}
</style>
