import {describe, expect, it} from 'vitest';
import {findMissingFromGenerated, findUnknownIcons, scanUsedIcons} from '../../../scripts/icons/lib.mjs';
import type {IconUse} from '../../../scripts/icons/lib.mjs';

const describeUses = (uses: IconUse[]): string[] =>
    uses.map((use) => `${use.className} used in ${use.files.join(', ')}`);

describe('Tabler icon subset', () => {
    const used = scanUsedIcons();

    it('finds the icons the sources use', () => {
        expect(used.size).toBeGreaterThan(50);
    });

    it('only uses icons that exist in the full Tabler fonts', () => {
        expect(describeUses(findUnknownIcons(used))).toEqual([]);
    });

    it('has a rule in the generated subset for every used icon (run npm run icons:subset)', () => {
        expect(describeUses(findMissingFromGenerated(used))).toEqual([]);
    });
});
