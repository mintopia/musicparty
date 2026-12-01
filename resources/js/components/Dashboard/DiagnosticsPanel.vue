<script setup lang="ts">
import {computed} from 'vue';
import type {DashboardControl} from '@/types';

const props = defineProps<{health: DashboardControl['health']}>();

const pollingDetail = computed(
    () =>
        ({
            off: 'Spotify is not polled; the Player reports playback.',
            on: 'Spotify is polled for playback.',
            backup: 'Spotify is polled only while the Player is not reporting.',
        })[props.health.polling],
);
</script>

<template>
    <div class="card" data-test="diagnostics">
        <div class="card-header"><h2 class="card-title">Diagnostics</h2></div>
        <div class="card-body">
            <dl class="diag-list mb-0">
                <dt>Player source</dt>
                <dd data-test="diag-source">{{ health.player.source ?? 'None' }}</dd>
                <dt>Device ID</dt>
                <dd data-test="diag-device-id">{{ health.device.id ?? 'None' }}</dd>
                <dt>Last report</dt>
                <dd data-test="diag-received-at">{{ health.receivedAt ?? 'Never' }}</dd>
                <dt>Polling</dt>
                <dd data-test="diag-polling">{{ pollingDetail }}</dd>
            </dl>
        </div>
    </div>
</template>

<style scoped>
.diag-list {
    display: grid;
    grid-template-columns: max-content minmax(0, 1fr);
    gap: var(--mp-space-1) 14px;
    font-size: 0.875rem;
}
.diag-list dt {
    color: var(--tblr-secondary);
    font-weight: 400;
}
.diag-list dd {
    margin: 0;
    overflow-wrap: anywhere;
}
</style>
