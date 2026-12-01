<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {partyCrumbs} from '@/lib/breadcrumbs';
import Toast from '@/components/Toast.vue';
import {Head} from '@inertiajs/vue3';
import {computed, onBeforeUnmount, provide, ref, watch} from 'vue';
import ControlRoom from '@/components/Dashboard/ControlRoom.vue';
import DeleteRequestDialog from '@/components/Dashboard/DeleteRequestDialog.vue';
import DiagnosticsPanel from '@/components/Dashboard/DiagnosticsPanel.vue';
import NeedsAttention from '@/components/Dashboard/NeedsAttention.vue';
import QuickLinks from '@/components/Dashboard/QuickLinks.vue';
import RequestsToggle from '@/components/Dashboard/RequestsToggle.vue';
import UpcomingList from '@/components/Dashboard/UpcomingList.vue';
import {useDashboardSync} from '@/composables/useDashboardSync';
import {useTicker} from '@/composables/useProgress';
import {notifyKey} from '@/lib/dashboard';
import {attentionIssue, derivePlaybackStatus} from '@/lib/playbackStatus';
import AppLayout from '@/layouts/AppLayout.vue';
import type {DashboardProps, DashboardRequest, LegacyPartyState} from '@/types';

const props = defineProps<DashboardProps>();
const PLAYBACK_ISSUES = ['relink_required', 'player_stale', 'no_device', 'outside'];

const state = ref<LegacyPartyState>(props.playerState);
const upNext = ref<DashboardRequest[]>(props.upNext);
const upcoming = ref(props.upcoming);
const attention = ref(props.attention);
const now = useTicker(
    () => props.control.health.receivedAt !== null,
    () => props.control.health.receivedAt,
);
const status = computed(() =>
    derivePlaybackStatus({
        control: props.control,
        state: state.value,
        host: props.host.name,
        hasWebPlayer: props.links.webPlayer !== null,
        now: now.value,
    }),
);
const issues = computed(() => {
    const own = attentionIssue(status.value);
    const rest = attention.value.issues.filter((issue) => !PLAYBACK_ISSUES.includes(issue.code));
    return own ? [own, ...rest] : rest;
});
const deleting = ref<DashboardRequest | null>(null);
const notice = ref<string | null>(null);
let noticeTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.playerState,
    (next) => {
        state.value = next;
    },
);
watch(
    () => props.upNext,
    (next) => {
        upNext.value = next;
    },
);
watch(
    () => props.upcoming,
    (next) => {
        upcoming.value = next;
    },
);
watch(
    () => props.attention,
    (next) => {
        attention.value = next;
    },
);

function notify(message: string): void {
    notice.value = message;
    if (noticeTimer !== null) {
        clearTimeout(noticeTimer);
    }
    noticeTimer = setTimeout(() => {
        notice.value = null;
        noticeTimer = null;
    }, 5000);
}

provide(notifyKey, notify);
const {connected} = useDashboardSync(props.party.code, {state, upNext, upcoming, attention});

onBeforeUnmount(() => {
    if (noticeTimer !== null) {
        clearTimeout(noticeTimer);
    }
});
</script>

<template>
    <AppLayout :title="`Dashboard - ${party.name}`">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...partyCrumbs(party), {label: 'Dashboard'}]" />
        </template>
        <template #header>
            <ControlRoom
                :code="party.code"
                :party-name="party.name"
                :host="host.name"
                :state="state"
                :control="control"
                :status="status"
                :links="links"
                :up-next="upNext"
                :total="upcoming.total"
                :queue-url="links.songs"
                :can-control="can.control"
                :can-moderate="can.moderate"
                :can-start="party.canManage"
                :my-rating="myRating"
                :connected="connected"
                @delete="deleting = $event"
            />
        </template>
        <Head :title="`Dashboard - ${party.name}`" />
        <Toast v-if="notice" :message="notice" variant="danger" data-test="notice" @dismiss="notice = null" />
        <div class="row g-4">
            <div class="col-lg-7">
                <UpcomingList
                    :code="party.code"
                    :items="upcoming.items"
                    :total="upcoming.total"
                    :queue-url="links.songs"
                    :fallback-settings-url="links.fallbackSettings"
                    :can-manage="party.canManage"
                    :has-fallback-playlist="hasFallbackPlaylist"
                    :can-moderate="can.moderate"
                    :can-downvote="party.downvotes"
                    :timezone="timezone"
                    @delete="deleting = $event"
                />
            </div>
            <div class="col-lg-5">
                <NeedsAttention
                    :code="party.code"
                    :issues="issues"
                    :flagged="attention.flagged"
                    :flagged-total="attention.flaggedTotal"
                    :flagged-url="links.flagged"
                    :can-moderate="can.moderate"
                    :web-player-url="links.webPlayer"
                    :relink-url="links.relink"
                    :device-id="control.start.selectedDeviceId"
                />
                <RequestsToggle
                    v-if="party.canManage"
                    class="mb-3"
                    :code="party.code"
                    :allow-requests="party.allowRequests"
                />
                <QuickLinks class="mb-3" :links="links" :can-manage="party.canManage" />
                <DiagnosticsPanel :health="control.health" />
            </div>
        </div>
        <DeleteRequestDialog :code="party.code" :request="deleting" @close="deleting = null" />
    </AppLayout>
</template>
