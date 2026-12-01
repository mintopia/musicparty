<script setup lang="ts">
import {router} from '@inertiajs/vue3';
import {ref} from 'vue';
import {toggle} from '@/routes/parties/requests';

const props = defineProps<{code: string; allowRequests: boolean}>();
const saving = ref(false);

function change(event: Event): void {
    const next = (event.target as HTMLInputElement).checked;
    saving.value = true;
    router.patch(
        toggle({party: props.code}).url,
        {allow_requests: next},
        {
            preserveScroll: true,
            only: ['party'],
            onFinish: () => (saving.value = false),
        },
    );
}
</script>

<template>
    <div class="card" data-test="requests-toggle">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
            <label class="mb-0" for="dashboard-allow-requests">
                <span class="fw-medium d-block">Accept requests</span>
                <span class="text-secondary small" data-test="requests-state">{{
                    allowRequests ? 'Guests can request songs.' : 'Requests are off. Guests cannot add songs.'
                }}</span>
            </label>
            <span class="form-check form-switch mb-0 ps-0 min-height-0">
                <input
                    id="dashboard-allow-requests"
                    type="checkbox"
                    role="switch"
                    class="form-check-input m-0"
                    data-test="requests-switch"
                    :checked="allowRequests"
                    :disabled="saving"
                    @change="change"
                />
            </span>
        </div>
    </div>
</template>
