<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import NotificationSecretPanel from '@/components/NotificationSecretPanel.vue';
import NotificationRow from '@/components/NotificationRow.vue';
import type {NotificationDraft, NotificationRow as NotificationRowData, NotificationSecret} from '@/lib/notifications';

defineProps<{
    notifications: NotificationRowData[];
    drafts: Record<string, NotificationDraft>;
    errors: Record<string, string>;
    partyCode: string;
    secret: NotificationSecret;
}>();
</script>

<template>
    <EmptyState
        v-if="notifications.length === 0"
        icon="ti-webhook"
        title="No Notifications available"
        description="This instance has no Notification events."
    />
    <section v-else class="notification-group" data-test="integrations-tab">
        <h2 class="notification-group-heading">
            Notifications <span class="notification-group-count">{{ notifications.length }}</span>
        </h2>
        <p class="notification-group-lede">
            Post party events to a Discord channel or any HTTPS address. Discord webhook addresses get a rich message;
            anything else gets JSON.
        </p>
        <NotificationRow
            v-for="row in notifications"
            :key="row.event"
            v-model:url="drafts[row.event]!.url"
            v-model:enabled="drafts[row.event]!.enabled"
            :row="row"
            :party-code="partyCode"
            :error="errors[row.event]"
        />
        <NotificationSecretPanel :party-code="partyCode" :secret="secret" />
    </section>
</template>

<style scoped>
.notification-group-heading {
    display: flex;
    align-items: center;
    gap: var(--mp-space-2);
    margin: 0;
    font-size: 1.125rem;
    font-weight: 700;
}

.notification-group-count {
    padding: 0 var(--mp-space-2);
    border-radius: var(--mp-radius-pill);
    background: var(--tblr-bg-surface-secondary);
    color: var(--tblr-secondary);
    font-size: 0.75rem;
    font-weight: 600;
}

.notification-group-lede {
    max-width: 65ch;
    margin: var(--mp-space-1) 0 0;
    color: var(--tblr-secondary);
    font-size: 0.9375rem;
}
</style>
