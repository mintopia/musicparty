import {usePage} from '@inertiajs/vue3';
import {onBeforeUnmount, ref, type Ref} from 'vue';
import {useEcho} from '@/composables/useEcho';
import type {SharedProps} from '@/types';

type RejectedPayload = {id?: number; message: string; track?: {name?: string}; party?: unknown};
type UserChannel = {
    listen(event: string, cb: (payload: RejectedPayload) => void): unknown;
    stopListening(event: string, cb?: (payload: never) => void): unknown;
};

const NOTICE_MS = 5000;
const listeners = new Set<(payload: RejectedPayload) => void>();

export function onRequestRejected(listener: (payload: RejectedPayload) => void): void {
    listeners.add(listener);
    onBeforeUnmount(() => listeners.delete(listener));
}

export function useRejectionNotice(): {notice: Ref<string | null>} {
    const notice = ref<string | null>(null);
    const page = usePage<SharedProps>();
    const user = page.props.auth?.user;
    if (!user || !page.props.reverb) {
        return {notice};
    }

    let timer: ReturnType<typeof setTimeout> | null = null;
    const handler = (payload: RejectedPayload): void => {
        notice.value = `Your request${payload.track?.name ? ` for ${payload.track.name}` : ''} was rejected: ${payload.message}`;
        if (timer !== null) {
            clearTimeout(timer);
        }
        timer = setTimeout(() => {
            notice.value = null;
            timer = null;
        }, NOTICE_MS);
        listeners.forEach((listener) => listener(payload));
    };

    const channel = useEcho().privateChannel(`user.${user.id}`) as UserChannel;
    channel.listen('FlaggedRequestRejected', handler);
    onBeforeUnmount(() => {
        channel.stopListening('FlaggedRequestRejected', handler);
        if (timer !== null) {
            clearTimeout(timer);
        }
    });

    return {notice};
}
