import {router} from '@inertiajs/vue3';
import axios from 'axios';
import {ref, toValue, type MaybeRefOrGetter} from 'vue';
import {confirmRequest} from '@/composables/useRequestConfirmation';
import {useRequestTrack} from '@/composables/useRequestTrack';
import {flaggedWithdrawUrl} from '@/lib/flagged';
import {rememberOwnRequest} from '@/lib/ownRequests';
import {destroy} from '@/routes/api/v1/parties/upcomingsongs';
import {store as storeVote} from '@/routes/api/v1/parties/upcomingsongs/vote';
import type {TrackAnnotation} from '@/types';

export function useTrackVoting(party: MaybeRefOrGetter<string>, reloadKey: string) {
    const message = ref<string | null>(null);
    const notice = ref<string | null>(null);
    const {status, reason, requestId, request} = useRequestTrack(party);

    function showMessage(text: string): void {
        message.value = text;
        setTimeout(() => {
            message.value = null;
        }, 5000);
    }

    function showNotice(text: string): void {
        notice.value = text;
        setTimeout(() => {
            notice.value = null;
        }, 5000);
    }

    async function requestTrack(track: TrackAnnotation): Promise<void> {
        await request(track.id);
        if (status.value === 'success' || status.value === 'awaiting') {
            rememberOwnRequest(requestId.value);
            confirmRequest(track, status.value === 'success' ? 'added' : 'approval');
            if (status.value === 'awaiting') {
                showNotice(reason.value ?? 'Your request is awaiting approval');
            }
            router.reload({only: [reloadKey]});
        } else if (status.value === 'blocked' || status.value === 'error') {
            showMessage(reason.value ?? 'This track cannot be requested.');
        }
    }

    async function withdraw(track: TrackAnnotation): Promise<void> {
        const awaiting = track.awaiting_approval === true || track.flagged_request_id != null;
        const upcomingId = track.flagged_request_id ?? track.queue.upcoming_id ?? 0;
        const url = awaiting
            ? flaggedWithdrawUrl(toValue(party), upcomingId)
            : destroy({party: toValue(party), upcomingsong: upcomingId}).url;
        try {
            await axios.delete(url);
            router.reload({only: [reloadKey]});
        } catch (error) {
            const serverMessage = axios.isAxiosError(error)
                ? (error.response?.data as {message?: string} | undefined)?.message
                : undefined;
            showMessage(serverMessage ?? 'This request could not be withdrawn.');
        }
    }

    async function vote(track: TrackAnnotation, value: -1 | 0 | 1): Promise<void> {
        const route = storeVote({party: toValue(party), upcomingsong: track.queue.upcoming_id as number});
        try {
            const response = await axios.request({url: route.url, method: route.method, data: {vote: value}});
            const data = response.data.data as {score: number; vote: number | null; user: string | null};
            track.queue = {...track.queue, score: data.score, vote: data.vote, requested_by: data.user};
        } catch (error) {
            if (axios.isAxiosError(error) && error.response?.status === 400) {
                showMessage((error.response.data as {message: string}).message);
            }
        }
    }

    return {message, notice, requestTrack, withdraw, vote};
}
