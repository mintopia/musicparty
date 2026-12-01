<script setup lang="ts">
import axios from 'axios';
import {computed, ref} from 'vue';
import {detectDestination, isHttpsUrl} from '@/lib/notifications';
import {test as sendTestRoute} from '@/routes/parties/notifications';
import type {NotificationRow} from '@/lib/notifications';

const props = defineProps<{
    row: NotificationRow;
    partyCode: string;
    error?: string;
}>();

const url = defineModel<string>('url', {required: true});
const enabled = defineModel<boolean>('enabled', {required: true});

const id = computed(() => `notification-${props.row.event}`);
const destination = computed(() => detectDestination(url.value));
const icon = computed(() => (destination.value === 'discord' ? 'ti-brand-discord' : 'ti-webhook'));
const insecure = computed(() => url.value.trim() !== '' && !isHttpsUrl(url.value));

const testing = ref(false);
const testResult = ref<{ok: boolean; message: string} | null>(null);
const canTest = computed(() => isHttpsUrl(url.value) && !testing.value);

async function sendTest(): Promise<void> {
    testing.value = true;
    testResult.value = null;
    try {
        const {data} = await axios.post<{ok: boolean; status: number | null; message: string}>(
            sendTestRoute({party: props.partyCode, event: props.row.event}).url,
            {url: url.value.trim()},
        );
        testResult.value = {ok: data.ok, message: data.ok ? data.message : `Test failed: ${data.message}`};
    } catch (error) {
        const message = axios.isAxiosError(error) ? error.response?.data?.message : undefined;
        testResult.value = {ok: false, message: `Test failed: ${message ?? 'Could not reach the server.'}`};
    } finally {
        testing.value = false;
    }
}

const when = (iso: string | null): string => (iso === null ? '' : new Date(iso).toLocaleString());
</script>

<template>
    <div :id="id" class="notification-row" :class="{'notification-row-off': !enabled}" :data-test="id">
        <div class="notification-head">
            <span class="notification-icon" :class="{'notification-icon-off': !enabled}" aria-hidden="true">
                <i class="ti" :class="icon"></i>
            </span>
            <div class="notification-text">
                <div class="notification-title">
                    <label class="notification-name" :for="`${id}-enabled`">{{ row.label }}</label>
                    <span
                        v-if="destination === 'json'"
                        class="notification-badge"
                        title="Posts a JSON message to this address"
                        data-test="notification-json-badge"
                        >JSON</span
                    >
                </div>
                <p class="notification-description">{{ row.description }}</p>
            </div>
            <div class="notification-actions">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="!canTest"
                    data-test="notification-send-test"
                    @click="sendTest"
                >
                    <i class="ti" :class="testing ? 'ti-loader-2' : 'ti-send'" aria-hidden="true"></i>
                    {{ testing ? 'Sending…' : 'Send test' }}
                </button>
                <span class="form-check form-switch mb-0 ps-0 min-height-0 notification-switch">
                    <input
                        :id="`${id}-enabled`"
                        v-model="enabled"
                        type="checkbox"
                        role="switch"
                        class="form-check-input m-0"
                        :aria-label="`Enable ${row.label}`"
                        data-test="notification-enabled"
                    />
                </span>
            </div>
        </div>
        <div class="notification-body">
            <label class="visually-hidden" :for="`${id}-url`">{{ row.label }} address</label>
            <input
                :id="`${id}-url`"
                v-model="url"
                type="url"
                class="form-control"
                :class="{'is-invalid': error}"
                placeholder="https://discord.com/api/webhooks/… or any HTTPS address"
                autocomplete="off"
                spellcheck="false"
                data-test="notification-url"
            />
            <p v-if="error" class="invalid-feedback d-block mb-0" data-test="notification-error">{{ error }}</p>
            <p v-else-if="insecure" class="notification-hint" data-test="notification-url-hint">
                The address must start with https://
            </p>
            <p
                v-if="testResult"
                class="notification-status"
                :class="{'is-error': !testResult.ok}"
                role="status"
                data-test="notification-test-result"
            >
                <i class="ti" :class="testResult.ok ? 'ti-check' : 'ti-alert-triangle'" aria-hidden="true"></i>
                {{ testResult.message }}
            </p>
            <p
                v-if="row.disabled_reason && !enabled"
                class="notification-status is-error"
                data-test="notification-disabled-reason"
            >
                <i class="ti ti-plug-off" aria-hidden="true"></i>
                Switched off: {{ row.disabled_reason }}. Fix the address and switch it back on.
            </p>
            <p v-if="row.last_error" class="notification-status is-error" data-test="notification-status">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                Last error {{ when(row.last_error_at) }}: {{ row.last_error }}
            </p>
            <p v-else-if="row.last_sent_at" class="notification-status" data-test="notification-status">
                <i class="ti ti-check" aria-hidden="true"></i>
                Last sent {{ when(row.last_sent_at) }}
            </p>
        </div>
    </div>
</template>

<style scoped>
.notification-row {
    margin-top: var(--mp-space-3);
    border: 1px solid var(--tblr-border-color);
    border-radius: var(--tblr-border-radius-lg, 0.5rem);
    background: var(--tblr-bg-surface);
    overflow: hidden;
}

.notification-head {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: start;
    gap: var(--mp-space-3) var(--mp-space-4);
    padding: var(--mp-space-4) 1.25rem var(--mp-space-2);
}

.notification-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    inline-size: 2.5rem;
    block-size: 2.5rem;
    border-radius: var(--tblr-border-radius);
    background: var(--tblr-primary);
    color: var(--tblr-primary-fg, #fff);
    font-size: 1.25rem;
}

.notification-icon-off {
    background: var(--tblr-bg-surface-secondary);
    color: var(--tblr-secondary);
}

.notification-text {
    min-width: 0;
}

.notification-title {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--mp-space-1) var(--mp-space-2);
}

.notification-name {
    margin: 0;
    font-size: 1.0625rem;
    font-weight: 600;
    color: var(--tblr-body-color);
}

.notification-badge {
    padding: 0.0625rem var(--mp-space-2);
    border-radius: var(--mp-radius-pill);
    background: var(--tblr-bg-surface-secondary);
    color: var(--tblr-secondary);
    font-size: 0.6875rem;
    font-weight: 700;
    letter-spacing: 0.06em;
}

.notification-description {
    max-width: 65ch;
    margin: var(--mp-space-1) 0 0;
    color: var(--tblr-secondary);
    font-size: 0.9375rem;
    line-height: 1.5;
}

.notification-actions {
    display: flex;
    align-items: center;
    gap: var(--mp-space-3);
}

.notification-switch .form-check-input {
    inline-size: 2.5rem;
    block-size: 1.375rem;
    float: none;
}

.notification-body {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    padding: var(--mp-space-1) 1.25rem var(--mp-space-4);
}

.notification-hint {
    margin: 0;
    color: color-mix(in oklab, var(--tblr-warning) 65%, var(--tblr-body-color));
    font-size: 0.8125rem;
}

.notification-status {
    display: flex;
    align-items: baseline;
    gap: 0.375rem;
    margin: 0;
    color: var(--tblr-secondary);
    font-size: 0.8125rem;
}

.notification-status.is-error {
    color: var(--tblr-danger);
}

@media (max-width: 767.98px) {
    .notification-head {
        grid-template-columns: auto minmax(0, 1fr);
        padding: 0.875rem var(--mp-space-4) var(--mp-space-2);
    }

    .notification-actions {
        grid-column: 1 / -1;
        justify-content: space-between;
    }

    .notification-switch {
        display: inline-flex;
        align-items: center;
        min-block-size: 44px;
    }

    .notification-body {
        padding-inline: var(--mp-space-4);
    }
}
</style>
