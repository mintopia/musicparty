<script setup lang="ts">
import {router} from '@inertiajs/vue3';
import {ref} from 'vue';
import type {NotificationSecret} from '@/lib/notifications';
import {secret as secretRoute} from '@/routes/parties/notifications';

const props = defineProps<{
    partyCode: string;
    secret: NotificationSecret;
}>();

const busy = ref(false);

function regenerate(): void {
    if (
        props.secret.exists &&
        !window.confirm(
            'Regenerate the signing secret? Receivers using the old one will reject Notifications until updated.',
        )
    ) {
        return;
    }
    busy.value = true;
    router.post(
        secretRoute(props.partyCode).url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="notification-secret" data-test="notification-secret">
        <div class="notification-secret-head">
            <h3 class="notification-secret-title">Signing secret</h3>
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary"
                :disabled="busy"
                data-test="notification-secret-regenerate"
                @click="regenerate"
            >
                {{ secret.exists ? 'Regenerate' : 'Generate' }}
            </button>
        </div>
        <p v-if="secret.revealed" class="notification-secret-reveal" data-test="notification-secret-value">
            <code>{{ secret.revealed }}</code>
            <span class="notification-secret-note">Copy it now; it will not be shown again.</span>
        </p>
        <p v-else-if="secret.exists" class="notification-secret-note" data-test="notification-secret-hidden">
            A secret is set. It is only shown when generated.
        </p>
        <p v-else class="notification-secret-note">
            One is created automatically the first time a JSON Notification is sent.
        </p>
        <p class="notification-secret-note">
            Every JSON Notification (not Discord) carries
            <code>X-MusicParty-Signature: t=&lt;unix timestamp&gt;,v1=&lt;hex&gt;</code>. To verify, compute HMAC-SHA256
            over <code>"&lt;timestamp&gt;.&lt;raw request body&gt;"</code> with the secret, compare it to
            <code>v1</code> in constant time, and reject old timestamps.
        </p>
    </div>
</template>

<style scoped>
.notification-secret {
    margin-top: 1rem;
    padding: 0.875rem 1rem;
    border: 1px solid var(--tblr-border-color);
    border-radius: var(--tblr-border-radius);
    background: var(--tblr-bg-surface);
}

.notification-secret-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.notification-secret-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
}

.notification-secret-reveal {
    margin: 0.5rem 0 0;
    word-break: break-all;
}

.notification-secret-note {
    margin: 0.5rem 0 0;
    color: var(--tblr-secondary);
    font-size: 0.875rem;
}

.notification-secret-reveal .notification-secret-note {
    display: block;
}
</style>
