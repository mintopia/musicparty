import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {playFlip, snapshotRows} from '@/lib/springFlip';

const VIEWPORT = 800;

function buildList(tops: Record<string, number>): {container: HTMLElement; rows: Map<string, HTMLElement>} {
    const container = document.createElement('div');
    const rows = new Map<string, HTMLElement>();
    for (const key of Object.keys(tops)) {
        const row = document.createElement('div');
        row.dataset.flipKey = key;
        container.append(row);
        rows.set(key, row);
    }
    document.body.append(container);

    return {container, rows};
}

function place(rows: Map<string, HTMLElement>, tops: Record<string, number>): void {
    for (const [key, row] of rows) {
        row.getBoundingClientRect = () => ({top: tops[key]}) as DOMRect;
    }
}

describe('playFlip', () => {
    const calls: string[] = [];
    let animate: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        calls.length = 0;
        animate = vi.fn(function (this: HTMLElement) {
            calls.push(`animate:${this.dataset.flipKey}`);

            return {finished: new Promise(() => undefined), id: '', cancel: vi.fn()};
        });
        Object.defineProperty(Element.prototype, 'animate', {value: animate, configurable: true, writable: true});
        Object.defineProperty(Element.prototype, 'getAnimations', {value: () => [], configurable: true});
        vi.stubGlobal('innerHeight', VIEWPORT);
    });
    afterEach(() => {
        vi.unstubAllGlobals();
        Reflect.deleteProperty(Element.prototype, 'animate');
        Reflect.deleteProperty(Element.prototype, 'getAnimations');
        document.body.replaceChildren();
    });

    it('reads every row position before it starts any animation', () => {
        const {container, rows} = buildList({a: 0, b: 100, c: 200});
        place(rows, {a: 0, b: 100, c: 200});
        const before = snapshotRows(container);
        place(rows, {a: 200, b: 0, c: 100});
        for (const [key, row] of rows) {
            const read = row.getBoundingClientRect;
            row.getBoundingClientRect = () => {
                calls.push(`read:${key}`);

                return read.call(row);
            };
        }

        playFlip(container, before);

        const firstAnimate = calls.findIndex((call) => call.startsWith('animate:'));
        expect(firstAnimate).toBeGreaterThan(0);
        expect(calls.slice(firstAnimate).some((call) => call.startsWith('read:'))).toBe(false);
        expect(calls.filter((call) => call.startsWith('animate:')).length).toBeGreaterThanOrEqual(3);
    });

    it('does not read the resting colour when highlighting a rising row', () => {
        const {container, rows} = buildList({a: 0, b: 100});
        place(rows, {a: 0, b: 100});
        const before = snapshotRows(container);
        rows.get('a')!.before(rows.get('b')!);
        place(rows, {b: 0, a: 100});
        const style = vi.spyOn(window, 'getComputedStyle');

        playFlip(container, before);

        expect(style).not.toHaveBeenCalled();
        const edge = animate.mock.calls.find(([frames]) => (frames as Keyframe[]).length === 3);
        const last = (edge![0] as Keyframe[]).at(-1)!;
        expect(last).not.toHaveProperty('backgroundColor');
        style.mockRestore();
    });

    it('leaves rows that stay off-screen on the same side unanimated', () => {
        const {container, rows} = buildList({a: 0, b: 100, far1: 5000, far2: 5100});
        place(rows, {a: 0, b: 100, far1: 5000, far2: 5100});
        const before = snapshotRows(container);
        place(rows, {a: 100, b: 0, far1: 5100, far2: 5000});

        playFlip(container, before);

        const animated = calls.filter((call) => call.startsWith('animate:')).map((call) => call.slice(8));
        expect(animated).toContain('a');
        expect(animated).toContain('b');
        expect(animated).not.toContain('far1');
        expect(animated).not.toContain('far2');
    });

    it('still animates a row that jumps from off-screen into view', () => {
        const {container, rows} = buildList({a: 0, far: 5000});
        place(rows, {a: 0, far: 5000});
        const before = snapshotRows(container);
        place(rows, {a: 100, far: 0});

        playFlip(container, before);

        expect(calls).toContain('animate:far');
    });
});
