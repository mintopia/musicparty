import {handoffActive} from '@/lib/motionGate';

export type SpringSpec = {zeta: number; omega: number; durationMs: number};

export const MOVE_SPRING: SpringSpec = {zeta: 0.74, omega: 21, durationMs: 330};
export const ROLL_SPRING: SpringSpec = {zeta: 0.86, omega: 26, durationMs: 280};

const FLIP_ID = 'mp-flip';
const EDGE_ID = 'mp-flip-edge';
const FALLBACK_EASING = 'cubic-bezier(0.2, 0.8, 0.2, 1)';

export function canAnimate(): boolean {
    if (typeof Element === 'undefined' || typeof Element.prototype.animate !== 'function') {
        return false;
    }

    return !(typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches);
}

export function motionEnabled(): boolean {
    return !handoffActive.value && canAnimate();
}

export function springSamples({zeta, omega, durationMs}: SpringSpec): number[] {
    const steps = Math.max(8, Math.round(durationMs / 16));
    const damped = omega * Math.sqrt(1 - zeta * zeta);
    const samples: number[] = [];
    for (let step = 0; step <= steps; step++) {
        const seconds = ((step / steps) * durationMs) / 1000;
        samples.push(
            1 -
                Math.exp(-zeta * omega * seconds) *
                    (Math.cos(damped * seconds) + ((zeta * omega) / damped) * Math.sin(damped * seconds)),
        );
    }
    samples[steps] = 1;

    return samples;
}

export function springEasing(spec: SpringSpec): string {
    const supported = typeof CSS !== 'undefined' && CSS.supports('animation-timing-function', 'linear(0, 1)');
    if (!supported) {
        return FALLBACK_EASING;
    }

    return `linear(${springSamples(spec)
        .map((sample) => Number(sample.toFixed(4)))
        .join(', ')})`;
}

export type RowSnapshot = {tops: Map<string, number>; order: string[]};

function rowsOf(container: HTMLElement): HTMLElement[] {
    return Array.from(container.children).filter(
        (child): child is HTMLElement =>
            child instanceof HTMLElement &&
            child.dataset.flipKey !== undefined &&
            !child.classList.contains('queue-leave-active'),
    );
}

export function snapshotRows(container: HTMLElement): RowSnapshot {
    const rows = rowsOf(container);
    const tops = new Map(rows.map((row) => [row.dataset.flipKey as string, row.getBoundingClientRect().top]));
    rows.forEach((row) => row.getAnimations().forEach((animation) => animation.id === FLIP_ID && animation.cancel()));

    return {tops, order: rows.map((row) => row.dataset.flipKey as string)};
}

function highlightRising(row: HTMLElement): void {
    const tint = 'color-mix(in oklab, var(--tblr-primary) 9%, var(--tblr-body-bg))';
    const edge = 'inset 3px 0 0 var(--tblr-primary)';
    row.style.zIndex = '3';
    // The last keyframe omits backgroundColor so the row's own colour is the implicit target.
    const animation = row.animate(
        [
            {backgroundColor: tint, boxShadow: edge, offset: 0},
            {backgroundColor: tint, boxShadow: edge, offset: 0.5},
            {boxShadow: 'inset 3px 0 0 transparent', offset: 1},
        ],
        {duration: 560, easing: 'ease-out'},
    );
    animation.id = EDGE_ID;
    const release = (): void => {
        if (!row.getAnimations().some((other) => other !== animation && other.id === EDGE_ID)) {
            row.style.zIndex = '';
        }
    };
    animation.finished.then(release, release);
}

const OFFSCREEN_MARGIN_PX = 200;

function sideOfViewport(top: number): -1 | 0 | 1 {
    if (top < -OFFSCREEN_MARGIN_PX) {
        return -1;
    }

    return top > window.innerHeight + OFFSCREEN_MARGIN_PX ? 1 : 0;
}

export function playFlip(container: HTMLElement, before: RowSnapshot): void {
    const rows = rowsOf(container);
    const after = rows.map((row) => row.dataset.flipKey as string);
    const survivors = new Set(after.filter((key) => before.tops.has(key)));
    const rankBefore = new Map(before.order.filter((key) => survivors.has(key)).map((key, rank) => [key, rank]));
    const rankAfter = new Map(after.filter((key) => survivors.has(key)).map((key, rank) => [key, rank]));
    const easing = springEasing(MOVE_SPRING);

    const moves: Array<{row: HTMLElement; delta: number; rising: boolean}> = [];
    for (const row of rows) {
        const key = row.dataset.flipKey as string;
        const from = before.tops.get(key);
        if (from === undefined) {
            continue;
        }
        const to = row.getBoundingClientRect().top;
        const delta = from - to;
        if (Math.abs(delta) < 0.5) {
            continue;
        }
        const fromSide = sideOfViewport(from);
        if (fromSide !== 0 && fromSide === sideOfViewport(to)) {
            continue;
        }
        moves.push({row, delta, rising: (rankAfter.get(key) ?? 0) < (rankBefore.get(key) ?? 0)});
    }

    // Every layout read is done above; interleaving animate() calls would force a style recalc per row.
    for (const {row, delta, rising} of moves) {
        const flip = row.animate([{transform: `translateY(${delta}px)`}, {transform: 'translateY(0)'}], {
            duration: MOVE_SPRING.durationMs,
            easing,
        });
        flip.id = FLIP_ID;
        if (rising) {
            highlightRising(row);
        }
    }
}
