<script setup lang="ts">
import {Head, router} from '@inertiajs/vue3';
import {onBeforeUnmount, ref} from 'vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import {home} from '@/routes';
import {redirect} from '@/routes/login';
import {redeem as popupRedeem, start as popupStart} from '@/routes/login/popup';

defineProps<{providers: {code: string; name: string}[]; fromParty?: boolean}>();

interface LoginMessage {
    type: 'musicparty:login';
    status: 'success' | 'error';
    code: string | null;
    nonce: string;
    message: string | null;
}

const busy = ref(false);
const errorMessage = ref<string | null>(null);
const closedWithoutMessage = ref(false);
const embedded = window.self !== window.top;

let popupWindow: Window | null = null;
let expectedNonce = '';
let pollTimer: ReturnType<typeof setInterval> | null = null;

function generateNonce(): string {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

function isLoginMessage(data: unknown): data is LoginMessage {
    return typeof data === 'object' && data !== null && (data as {type?: unknown}).type === 'musicparty:login';
}

function stopWaiting(): void {
    window.removeEventListener('message', onMessage);
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    popupWindow = null;
    busy.value = false;
}

function onMessage(event: MessageEvent): void {
    if (event.origin !== window.location.origin || event.source !== popupWindow) {
        return;
    }
    if (!isLoginMessage(event.data) || event.data.nonce !== expectedNonce) {
        return;
    }
    const data = event.data;
    stopWaiting();
    if (data.status === 'success' && data.code) {
        router.post(popupRedeem.url(), {code: data.code});
        return;
    }
    errorMessage.value = data.message ?? 'Unable to log in';
}

function pollClosed(): void {
    if (popupWindow !== null && popupWindow.closed) {
        stopWaiting();
        closedWithoutMessage.value = true;
    }
}

function login(code: string): void {
    if (busy.value) {
        return;
    }
    errorMessage.value = null;
    closedWithoutMessage.value = false;
    expectedNonce = generateNonce();
    const opened = window.open(
        popupStart(code, {query: {nonce: expectedNonce}}).url,
        'musicparty-login',
        'popup,width=500,height=750',
    );
    if (opened === null) {
        if (embedded) {
            errorMessage.value = 'Your browser blocked the sign-in window. Allow pop-ups for this site and try again.';
            return;
        }
        window.location.href = redirect(code).url;
        return;
    }
    popupWindow = opened;
    busy.value = true;
    window.addEventListener('message', onMessage);
    pollTimer = setInterval(pollClosed, 500);
}

onBeforeUnmount(stopWaiting);
</script>

<template>
    <GuestLayout title="Log in">
        <Head title="Log in" />
        <div class="text-center">
            <h1 class="visually-hidden">Log in</h1>
            <p v-if="!fromParty">Log in to join the party.</p>
            <div v-if="errorMessage" class="alert alert-danger" role="alert" data-test="login-error">
                {{ errorMessage }}
            </div>
            <div v-if="closedWithoutMessage && embedded" class="alert alert-info" role="status" data-test="login-hint">
                Sign-in window closed. If you signed in there,
                <a :href="home().url" target="_blank" rel="noopener">open Music Party in a new tab</a>.
            </div>
            <p v-for="provider in providers" :key="provider.code">
                <a
                    :href="redirect(provider.code).url"
                    :class="[`d-block ms-auto btn btn-${provider.code}`, {disabled: busy}]"
                    :aria-busy="busy"
                    @click.prevent="login(provider.code)"
                >
                    <i :class="`icon ti ti-brand-${provider.code}`"></i>
                    Log in with {{ provider.name }}
                </a>
            </p>
        </div>
    </GuestLayout>
</template>
