import {effectScope, nextTick, ref, type EffectScope} from 'vue';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {ARRIVAL_CHIP_MS, useArrivalChip} from '@/composables/useArrivalChip';
import {ownRequestIds, rememberOwnRequest} from '@/lib/ownRequests';
import type {LegacyPartyState} from '@/types';

function stateFor(id: number | null, user: string | null = 'Sam'): LegacyPartyState {
    if (id === null) {
        return {now: null, next: null, current: null, status: null};
    }

    return {
        now: {
            provider_track_id: `t${id}`,
            name: `Track ${id}`,
            artists: [],
            album: {name: 'A', image_url: ''},
            length: 1,
            score: 0,
            user,
            fallback_name: null,
            css_classes: '',
        },
        next: null,
        current: {id, upcoming_song_id: 100 + id, provider_track_id: `t${id}`, user},
        status: null,
    };
}

describe('useArrivalChip', () => {
    let scope: EffectScope;

    beforeEach(() => {
        window.sessionStorage.clear();
        ownRequestIds.clear();
        scope = effectScope();
    });

    afterEach(() => scope.stop());

    const own = (...ids: number[]): void => ids.forEach((id) => rememberOwnRequest(100 + id));

    function setup(initial: LegacyPartyState) {
        const state = ref(initial);
        const api = scope.run(() => useArrivalChip(state))!;

        return {state, ...api};
    }

    it('shows when the playing track changes to the viewer’s own request', async () => {
        own(2);
        const {state, chip} = setup(stateFor(1, 'Priya'));

        state.value = stateFor(2, 'Sam');
        await nextTick();

        expect(chip.value).toEqual({id: 2, title: 'Track 2'});
    });

    it('stays quiet for other people’s tracks', async () => {
        own(1);
        const {state, chip} = setup(stateFor(1, 'Sam'));

        state.value = stateFor(2, 'Priya');
        await nextTick();

        expect(chip.value).toBeNull();
    });

    it('does not show for a track that is already playing on load', async () => {
        own(1);
        const {chip, yours} = setup(stateFor(1, 'Sam'));
        await nextTick();

        expect(yours.value).toBe(true);
        expect(chip.value).toBeNull();
    });

    it('stays quiet for another user who shares the requester’s nickname', async () => {
        const {state, chip, yours} = setup(stateFor(1, 'Priya'));

        state.value = stateFor(2, 'Sam');
        await nextTick();

        expect(yours.value).toBe(false);
        expect(chip.value).toBeNull();
    });

    it('shows once per request, even across a remount', async () => {
        own(2);
        const first = setup(stateFor(1, 'Priya'));
        first.state.value = stateFor(2, 'Sam');
        await nextTick();
        expect(first.chip.value).not.toBeNull();
        first.dismiss();

        first.state.value = stateFor(3, 'Priya');
        first.state.value = stateFor(2, 'Sam');
        await nextTick();
        expect(first.chip.value).toBeNull();

        const second = setup(stateFor(1, 'Priya'));
        second.state.value = stateFor(2, 'Sam');
        await nextTick();
        expect(second.chip.value).toBeNull();
    });

    it('dismisses itself after a few seconds', async () => {
        vi.useFakeTimers();
        try {
            own(2);
            const {state, chip} = setup(stateFor(1, 'Priya'));
            state.value = stateFor(2, 'Sam');
            await nextTick();
            expect(chip.value).not.toBeNull();

            vi.advanceTimersByTime(ARRIVAL_CHIP_MS);

            expect(chip.value).toBeNull();
        } finally {
            vi.useRealTimers();
        }
    });
});
