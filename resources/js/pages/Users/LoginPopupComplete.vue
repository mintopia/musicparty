<script setup lang="ts">
import {Head, router} from '@inertiajs/vue3';
import {onMounted} from 'vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import {buildPopupLoginMessage} from '@/lib/popupLogin';

const props = defineProps<{
    status: 'success' | 'error';
    code: string | null;
    nonce: string;
    message: string | null;
    fallbackUrl: string;
}>();

function closeWindow(): void {
    window.close();
}

onMounted(() => {
    const opener = window.opener as Window | null;
    if (opener !== null && !opener.closed) {
        opener.postMessage(
            buildPopupLoginMessage({
                status: props.status,
                code: props.code,
                nonce: props.nonce,
                message: props.message,
            }),
            window.location.origin,
        );
        window.close();
        return;
    }
    if (props.status === 'success') {
        router.visit(props.fallbackUrl);
    }
});
</script>

<template>
    <GuestLayout title="Log in">
        <Head title="Log in" />
        <div class="card">
            <div class="card-body text-center">
                <template v-if="status === 'success'">
                    <h1 class="h3">Signed in</h1>
                    <p class="text-secondary" role="status">Signed in, continuing…</p>
                    <div class="spinner-border text-primary mb-3" aria-hidden="true"></div>
                </template>
                <template v-else>
                    <h1 class="h3">Unable to log in</h1>
                    <div class="alert alert-danger" role="alert" data-test="popup-error">
                        {{ message ?? 'Unable to log in' }}
                    </div>
                    <p>
                        <a :href="fallbackUrl" data-test="popup-back">Back to log in</a>
                    </p>
                </template>
                <button type="button" class="btn btn-outline-secondary" data-test="popup-close" @click="closeWindow">
                    Close window
                </button>
            </div>
        </div>
    </GuestLayout>
</template>
