<script setup lang="ts">
import {providerIcon} from '@/lib/providerIcon';
import {Head, router, usePage} from '@inertiajs/vue3';
import {onBeforeUnmount, ref} from 'vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import {canSignInHere} from '@/lib/embedSignIn';
import {isPopupLoginMessage} from '@/lib/popupLogin';
import type {SharedProps} from '@/types';
import {home} from '@/routes';
import {redirect} from '@/routes/login';
import {redeem as popupRedeem, start as popupStart} from '@/routes/login/popup';

defineProps<{providers: {code: string; name: string}[]; fromParty?: boolean}>();

const busy = ref(false);
const errorMessage = ref<string | null>(null);
const closedWithoutMessage = ref(false);
const embedded = window.self !== window.top;
const needsNewTab = !canSignInHere(usePage<SharedProps>().props.frameSignInOrigins);
const newTabUrl = window.location.href;

let popupWindow: Window | null = null;
let expectedNonce = '';
let pollTimer: ReturnType<typeof setInterval> | null = null;
let graceTimer: ReturnType<typeof setTimeout> | null = null;

const CLOSE_GRACE_MS = 1000;

function generateNonce(): string {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

function stopWaiting(): void {
    window.removeEventListener('message', onMessage);
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    if (graceTimer !== null) {
        clearTimeout(graceTimer);
        graceTimer = null;
    }
    popupWindow = null;
    busy.value = false;
}

function onMessage(event: MessageEvent): void {
    if (event.origin !== window.location.origin || event.source !== popupWindow) {
        return;
    }
    if (!isPopupLoginMessage(event.data) || event.data.nonce !== expectedNonce) {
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
    if (popupWindow === null || !popupWindow.closed || pollTimer === null) {
        return;
    }
    clearInterval(pollTimer);
    pollTimer = null;
    // The popup posts then closes; its message event may still be queued.
    graceTimer = setTimeout(() => {
        stopWaiting();
        closedWithoutMessage.value = true;
    }, CLOSE_GRACE_MS);
}

function startPopupLogin(code: string): void {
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
        errorMessage.value = 'Your browser blocked the sign-in window. Allow pop-ups for this site and try again.';
        return;
    }
    popupWindow = opened;
    busy.value = true;
    window.addEventListener('message', onMessage);
    pollTimer = setInterval(pollClosed, 500);
}

function onLoginClick(event: MouseEvent, code: string): void {
    if (!embedded || needsNewTab) {
        return;
    }
    event.preventDefault();
    startPopupLogin(code);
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
            <p v-if="needsNewTab" data-test="frame-no-sign-in">You can't sign in inside this page.</p>
            <p v-if="needsNewTab">
                <a
                    :href="newTabUrl"
                    target="_blank"
                    rel="noopener"
                    class="d-block ms-auto btn btn-primary"
                    data-test="open-new-tab"
                >
                    <i class="icon ti ti-external-link"></i>
                    Open Music Party in a new tab
                </a>
            </p>
            <template v-else>
                <p v-for="provider in providers" :key="provider.code">
                    <a
                        :href="redirect(provider.code).url"
                        :class="[`d-block ms-auto btn btn-${provider.code}`, {disabled: busy}]"
                        :aria-busy="busy"
                        @click="onLoginClick($event, provider.code)"
                    >
                        <i :class="`icon ti ${providerIcon(provider.code)}`"></i>
                        Log in with {{ provider.name }}
                    </a>
                </p>
            </template>
        </div>
    </GuestLayout>
</template>
