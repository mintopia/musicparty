import {reactive, ref} from 'vue';
import type {TrackAnnotation} from '@/types';

export type RequestConfirmation = 'added' | 'approval';

export const CONFIRMATION_MS = 1200;

export const requestConfirmations = reactive(new Map<string, RequestConfirmation>());
export const requestAnnouncement = ref('');

export const confirmationKey = (track: Pick<TrackAnnotation, 'provider_id' | 'id'>): string =>
    `${track.provider_id}:${track.id}`;

const timers = new Map<string, ReturnType<typeof setTimeout>>();

export function confirmRequest(track: TrackAnnotation, kind: RequestConfirmation): void {
    const key = confirmationKey(track);
    const text = kind === 'added' ? `Added ${track.name} to the queue.` : `Sent ${track.name} for approval.`;
    clearTimeout(timers.get(key));
    requestConfirmations.set(key, kind);
    requestAnnouncement.value = text;
    timers.set(
        key,
        setTimeout(() => {
            timers.delete(key);
            requestConfirmations.delete(key);
            if (requestAnnouncement.value === text) {
                requestAnnouncement.value = '';
            }
        }, CONFIRMATION_MS),
    );
}
