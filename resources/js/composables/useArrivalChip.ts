import {computed, onScopeDispose, ref, watch, type Ref} from 'vue';
import {ownRequestIds} from '@/lib/ownRequests';
import type {LegacyPartyState} from '@/types';

export const ARRIVAL_CHIP_MS = 4000;

const STORAGE_KEY = 'mp-arrival-shown';

function readShown(): number[] {
    try {
        const parsed: unknown = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) ?? '[]');
        return Array.isArray(parsed) ? parsed.filter((id): id is number => typeof id === 'number') : [];
    } catch {
        return [];
    }
}

function rememberShown(id: number): void {
    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify([...readShown(), id].slice(-50)));
    } catch {
        return;
    }
}

export function isOwnRequest(state: LegacyPartyState): boolean {
    const requestId = state.current?.upcoming_song_id;

    return (
        typeof requestId === 'number' &&
        ownRequestIds.has(requestId) &&
        state.now !== null &&
        state.current?.provider_track_id === state.now.provider_track_id
    );
}

export function useArrivalChip(state: Ref<LegacyPartyState>) {
    const chip = ref<{id: number; title: string} | null>(null);
    const yours = computed(() => isOwnRequest(state.value));
    let timer: ReturnType<typeof setTimeout> | null = null;

    function dismiss(): void {
        chip.value = null;
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    watch(
        () => state.value.current?.id ?? null,
        (id, previous) => {
            if (id === null || id === previous || !yours.value || readShown().includes(id)) {
                return;
            }
            rememberShown(id);
            dismiss();
            chip.value = {id, title: state.value.now?.name ?? ''};
            timer = setTimeout(dismiss, ARRIVAL_CHIP_MS);
        },
    );

    onScopeDispose(dismiss);

    return {chip, yours, dismiss};
}
