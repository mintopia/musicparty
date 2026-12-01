<script setup lang="ts">
import {inject, ref} from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import {legacyFallbackName} from '@/lib/decoration';
import {deleteRequest, errorCode, notifyKey, reloadDashboard} from '@/lib/dashboard';
import type {DashboardRequest} from '@/types';

const props = defineProps<{code: string; request: DashboardRequest | null}>();
const emit = defineEmits<{close: []}>();

const notify = inject(notifyKey, () => undefined);
const busy = ref(false);

async function confirm(): Promise<void> {
    const request = props.request;
    if (request === null) {
        return;
    }
    busy.value = true;
    try {
        await deleteRequest(props.code, request.id);
    } catch (error) {
        const failure = errorCode(error);
        notify(
            failure.status === 400
                ? "That request was already sent to Spotify, so it can't be removed."
                : failure.message,
        );
    } finally {
        busy.value = false;
        emit('close');
        reloadDashboard();
    }
}
</script>

<template>
    <ConfirmDialog
        :model-value="request !== null"
        title="Remove this request?"
        icon="ti-trash"
        confirm-label="Remove request"
        test-prefix="delete"
        :busy="busy"
        @confirm="confirm"
        @cancel="emit('close')"
    >
        <template #message>
            <template v-if="request">
                <strong>{{ request.name }}</strong> by {{ request.artists.map((a) => a.name).join(', ') }}, requested by
                {{ request.user ?? legacyFallbackName(request) ?? 'the fallback playlist' }}, will leave the queue and
                its {{ request.score }} votes are lost.
            </template>
        </template>
    </ConfirmDialog>
</template>
