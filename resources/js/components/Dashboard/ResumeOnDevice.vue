<script setup lang="ts">
import {computed, ref, watch} from 'vue';
import DevicePicker from '@/components/Dashboard/DevicePicker.vue';
import {errorCode, fetchDevices, reloadDashboard, startPlayback} from '@/lib/dashboard';
import type {DashboardDevice} from '@/types';

const props = defineProps<{
    code: string;
    host: string;
    devices: DashboardDevice[];
    selectedDeviceId: string | null;
}>();

const open = ref(false);
const resuming = ref(false);
const refreshing = ref(false);
const error = ref<string | null>(null);
const devices = ref(props.devices);
const selected = ref<string | null>(props.selectedDeviceId);

watch(
    () => props.devices,
    (next) => {
        devices.value = next;
    },
);

const selectedDevice = computed(() => devices.value.find((device) => device.id === selected.value) ?? null);
const canResume = computed(
    () => !resuming.value && selectedDevice.value !== null && !selectedDevice.value.isRestricted,
);

async function refreshDevices(): Promise<void> {
    refreshing.value = true;
    error.value = null;
    try {
        devices.value = await fetchDevices(props.code);
        if (!devices.value.some((device) => device.id === selected.value)) {
            selected.value = devices.value.find((device) => device.isActive && !device.isRestricted)?.id ?? null;
        }
    } catch (failure) {
        error.value = errorCode(failure).message;
    } finally {
        refreshing.value = false;
    }
}

async function resume(): Promise<void> {
    if (!canResume.value) {
        return;
    }
    resuming.value = true;
    error.value = null;
    try {
        await startPlayback(props.code, selected.value);
        open.value = false;
        reloadDashboard();
    } catch (failure) {
        const result = errorCode(failure);
        error.value = result.message;
        if (result.code === 'device_not_found') {
            void refreshDevices();
        }
    } finally {
        resuming.value = false;
    }
}
</script>

<template>
    <div class="rod" data-test="resume-on-device">
        <button
            type="button"
            class="btn btn-ondark btn-sm"
            :aria-expanded="open"
            data-test="resume-toggle"
            @click="open = !open"
        >
            <i class="ti ti-devices me-1" aria-hidden="true"></i>Resume on…
        </button>
        <div v-if="open" class="rod-panel mt-2" data-test="resume-panel">
            <DevicePicker
                v-model="selected"
                :devices="devices"
                :host="host"
                :locked="resuming"
                :refreshing="refreshing"
                @refresh="refreshDevices"
            />
            <div class="d-flex gap-2 mt-2">
                <button
                    type="button"
                    class="btn btn-primary flex-grow-1"
                    :disabled="!canResume"
                    data-test="resume-here"
                    @click="resume"
                >
                    <span v-if="resuming" class="spinner-border spinner-border-sm me-1" role="status"></span>
                    Resume on {{ selectedDevice?.name ?? 'a device' }}
                </button>
                <button
                    v-if="devices.length > 0"
                    type="button"
                    class="btn btn-ondark"
                    aria-label="Refresh devices"
                    :disabled="refreshing || resuming"
                    data-test="refresh-devices-inline"
                    @click="refreshDevices"
                >
                    <span v-if="refreshing" class="spinner-border spinner-border-sm" role="status"></span>
                    <i v-else class="ti ti-refresh" aria-hidden="true"></i>
                </button>
            </div>
            <div v-if="error" class="rod-error small mt-2" role="alert" data-test="resume-error">{{ error }}</div>
        </div>
    </div>
</template>

<style scoped>
.rod-error {
    color: var(--mp-deck-accent-danger);
}
.btn-ondark {
    --tblr-btn-bg: var(--mp-deck-raised);
    --tblr-btn-border-color: var(--mp-deck-border-strong);
    --tblr-btn-color: var(--mp-deck-text);
    --tblr-btn-hover-bg: var(--mp-deck-raised-hover);
    --tblr-btn-hover-border-color: var(--mp-deck-border-strong);
    --tblr-btn-hover-color: var(--mp-deck-text);
    --tblr-btn-disabled-color: var(--mp-deck-disabled);
}
</style>
