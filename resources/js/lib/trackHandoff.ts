import {nextTick, readonly, ref} from 'vue';
import {setHandoffActive} from '@/lib/motionGate';
import type {LegacyTrack} from '@/types';

type Part = 'stage' | 'queue';

interface Submission {
    part: Part;
    apply: () => void;
    animate: boolean;
    movesUpNextToNowPlaying: boolean;
}

interface SubmitOptions {
    animate?: boolean;
    movesUpNextToNowPlaying?: boolean;
}

interface Plan {
    movesUpNextToNowPlaying: boolean;
    queue: boolean;
}

const PARTNER_WAIT_MS = 200;
const MAX_ROWS = 12;

const heldUntilPartnerArrives: Submission[] = [];
let timer: ReturnType<typeof setTimeout> | null = null;
const running = ref(false);

function setRunning(value: boolean): void {
    running.value = value;
    setHandoffActive(value);
}

export const handoffRunning = readonly(running);

export function trackKey(track: LegacyTrack | null | undefined): string | null {
    if (track === null || track === undefined) {
        return null;
    }

    return track.provider_track_id ?? `${track.name}|${track.length}`;
}

function canAnimate(): boolean {
    return (
        typeof document !== 'undefined' &&
        typeof document.startViewTransition === 'function' &&
        !running.value &&
        !document.hidden &&
        !window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

function take(): Submission[] {
    if (timer !== null) {
        clearTimeout(timer);
        timer = null;
    }

    return heldUntilPartnerArrives.splice(0);
}

export function flushHandoff(): void {
    for (const submission of take()) {
        submission.apply();
    }
}

function one(name: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-handoff="${name}"]`);
}

function setNames(names: Record<string, string>): void {
    for (const [role, name] of Object.entries(names)) {
        const element = one(role);
        if (element !== null) {
            element.style.viewTransitionName = name;
        }
    }
}

function queueRows(): HTMLElement[] {
    return Array.from(document.querySelectorAll<HTMLElement>('[data-handoff="queue-row"]')).slice(0, MAX_ROWS);
}

function clearNames(): void {
    document.querySelectorAll<HTMLElement>('[data-handoff]').forEach((element) => {
        element.style.viewTransitionName = '';
    });
}

function nameOldState(plan: Plan): void {
    if (plan.movesUpNextToNowPlaying) {
        setNames({
            backdrop: 'backdrop',
            'next-art': 'sleeve',
            'next-time': 'stime',
            'now-art': 'exit-sleeve',
            'now-title': 'exit-ttl',
            'now-artists': 'exit-sub',
            'now-by': 'exit-by',
            'now-album': 'exit-alb',
            'now-progress': 'exit-prog',
        });
    }
    if (plan.queue) {
        setNames({'queue-art': 'sa', 'next-meta': 'exit-stxt'});
        queueRows().forEach((row, index) => {
            row.style.viewTransitionName = index === 0 ? 'rout' : `qr-${row.dataset.songId}`;
        });
    }
}

function nameNewState(plan: Plan): void {
    if (plan.movesUpNextToNowPlaying) {
        setNames({
            backdrop: 'backdrop',
            'now-art': 'sleeve',
            'now-title': 'ttl',
            'now-artists': 'sub',
            'now-by': 'by',
            'now-album': 'alb',
            'now-progress': 'prog',
            'next-time': 'stime',
        });
    }
    if (plan.queue) {
        setNames({'next-art': 'sa', 'next-meta': 'stxt'});
        queueRows().forEach((row) => {
            row.style.viewTransitionName = `qr-${row.dataset.songId}`;
        });
    }
}

function staggerStyles(): HTMLStyleElement {
    const style = document.createElement('style');
    style.textContent = queueRows()
        .slice(1)
        .map(
            (row, index) =>
                `::view-transition-group(qr-${row.dataset.songId}){animation-delay:${100 + index * 26}ms;animation-duration:${500 + index * 18}ms}`,
        )
        .join('\n');
    document.head.append(style);

    return style;
}

function commit(): void {
    const submissions = take();
    if (submissions.length === 0) {
        return;
    }
    const plan: Plan = {
        movesUpNextToNowPlaying: submissions.some((submission) => submission.movesUpNextToNowPlaying),
        queue: submissions.some((submission) => submission.part === 'queue' && submission.animate),
    };
    const run = (): void => {
        for (const submission of submissions) {
            submission.apply();
        }
    };
    if ((!plan.movesUpNextToNowPlaying && !plan.queue) || !canAnimate()) {
        run();

        return;
    }

    setRunning(true);
    nameOldState(plan);
    const style = staggerStyles();
    try {
        const transition = document.startViewTransition(async () => {
            run();
            await nextTick();
            clearNames();
            nameNewState(plan);
        });
        void transition.finished
            .catch(() => undefined)
            .finally(() => {
                clearNames();
                style.remove();
                setRunning(false);
            });
    } catch {
        clearNames();
        style.remove();
        setRunning(false);
        run();
    }
}

export function submitHandoff(part: Part, apply: () => void, options: SubmitOptions = {}): void {
    const animate = options.animate ?? true;
    const submission: Submission = {
        part,
        apply,
        animate,
        movesUpNextToNowPlaying: options.movesUpNextToNowPlaying ?? false,
    };

    if (!animate) {
        if (heldUntilPartnerArrives.length === 0) {
            apply();
        } else {
            heldUntilPartnerArrives.push(submission);
        }

        return;
    }
    if (!canAnimate()) {
        flushHandoff();
        apply();

        return;
    }

    heldUntilPartnerArrives.push(submission);
    const parts = new Set(heldUntilPartnerArrives.filter((held) => held.animate).map((held) => held.part));
    if (parts.size > 1) {
        commit();

        return;
    }
    timer ??= setTimeout(commit, PARTNER_WAIT_MS);
}
