<script setup lang="ts">
import {computed, onMounted, ref, watch} from 'vue';
import {canAnimate, motionEnabled, ROLL_SPRING, springEasing} from '@/lib/springFlip';

const props = defineProps<{value: number}>();

/** A column's roll in continuous digit space: `from` and `to` may run past 9 or below 0. */
type Roll = {animation: Animation; from: number; to: number};

const stack = ref<HTMLElement | null>(null);
const rolling = ref(canAnimate());
const text = computed(() => String(props.value));
const rolls = new WeakMap<HTMLElement, Roll>();
const digitOf = (value: number): string => String(((value % 10) + 10) % 10);
const offset = (cells: number): string => `translateY(${-Number(cells.toFixed(4))}lh)`;

function fill(column: HTMLElement, first: number, last: number): void {
    const cells = [];
    for (let value = first; value <= last; value++) {
        const cell = document.createElement('i');
        cell.dataset.d = digitOf(value);
        cells.push(cell);
    }
    column.replaceChildren(...cells);
}

function rest(column: HTMLElement, digit: number): void {
    rolls.get(column)?.animation.cancel();
    rolls.delete(column);
    column.dataset.d = String(digit);
    column.style.transform = '';
    fill(column, digit, digit);
}

function makeColumn(digit: number): HTMLElement {
    const column = document.createElement('span');
    column.className = 'odo-col';
    rest(column, digit);

    return column;
}

function build(value: number): void {
    const root = stack.value;
    if (root === null) {
        return;
    }
    const sign = document.createElement('span');
    sign.className = 'odo-sign';
    sign.textContent = value < 0 ? '−' : '';
    root.replaceChildren(sign, ...Array.from(String(Math.abs(value)), (digit) => makeColumn(Number(digit))));
}

function shownValue(column: HTMLElement): number {
    const current = rolls.get(column);
    if (current === undefined) {
        return Number(column.dataset.d);
    }
    const progress = current.animation.effect?.getComputedTiming().progress ?? 1;

    return current.from + (current.to - current.from) * progress;
}

function roll(next: number, previous: number): void {
    const root = stack.value;
    if (root === null) {
        return;
    }
    const digits = Array.from(String(Math.abs(next)), Number);
    const sign = root.firstElementChild as HTMLElement;
    sign.textContent = next < 0 ? '−' : '';
    const columns = Array.from(root.querySelectorAll<HTMLElement>('.odo-col'));
    while (columns.length < digits.length) {
        const column = makeColumn(digits[digits.length - columns.length - 1]);
        sign.after(column);
        columns.unshift(column);
    }
    while (columns.length > digits.length) {
        rolls.get(columns[0])?.animation.cancel();
        columns.shift()?.remove();
    }
    const animate = motionEnabled();
    const direction = Math.abs(next) >= Math.abs(previous) ? 1 : -1;
    columns.forEach((column, position) => {
        const digit = digits[position];
        const current = Number(column.dataset.d);
        const steps = direction > 0 ? (digit - current + 10) % 10 : -((current - digit + 10) % 10);
        if (!animate) {
            if (steps !== 0 || rolls.has(column)) {
                rest(column, digit);
            }

            return;
        }
        if (steps === 0) {
            return;
        }
        const from = shownValue(column) - (current + steps - digit);
        rolls.get(column)?.animation.cancel();
        const first = Math.floor(Math.min(from, digit)) - 1;
        const last = Math.ceil(Math.max(from, digit)) + 1;
        fill(column, first, last);
        column.dataset.d = String(digit);
        column.style.transform = offset(digit - first);
        const animation = column.animate([{transform: offset(from - first)}, {transform: offset(digit - first)}], {
            duration: ROLL_SPRING.durationMs,
            easing: springEasing(ROLL_SPRING),
        });
        rolls.set(column, {animation, from, to: digit});
        animation.finished.then(
            () => rolls.get(column)?.animation === animation && rest(column, digit),
            () => undefined,
        );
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

.rolling-number .odo {
    display: flex;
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
