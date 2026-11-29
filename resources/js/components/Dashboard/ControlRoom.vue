<script setup lang="ts">
import {computed, inject, onBeforeUnmount, ref} from 'vue';
import NowPlayingBackdrop from '@/components/NowPlayingBackdrop.vue';
import PlayerUnit from '@/components/Dashboard/PlayerUnit.vue';
import StartPlaybackPanel from '@/components/Dashboard/StartPlaybackPanel.vue';
import UpNextDeck from '@/components/Dashboard/UpNextDeck.vue';
import {errorCode, notifyKey, refreshPlayback, reloadDashboard} from '@/lib/dashboard';
import {isWhamageddon} from '@/lib/decoration';
import type {PlaybackStatus} from '@/lib/playbackStatus';
import type {DashboardControl, DashboardProps, DashboardRequest, LegacyPartyState, MyRating} from '@/types';

const props = withDefaults(
    defineProps<{
        code: string;
        partyName: string;
        host: string;
        state: LegacyPartyState;
        control: DashboardControl;
        status: PlaybackStatus;
        links: DashboardProps['links'];
        upNext: DashboardRequest[];
        total: number;
        queueUrl: string;
        canControl: boolean;
        canModerate: boolean;
        canStart?: boolean;
        myRating?: MyRating | null;
        connected?: boolean;
    }>(),
    {myRating: null, connected: true, canStart: true},
);
const emit = defineEmits<{delete: [request: DashboardRequest]}>();

const showDeck = computed(
    () =>
        ['playing', 'paused'].includes(props.status.kind) &&
        !['relink_required', 'premium_required'].includes(props.control.start.state),
);
const dotTone = computed(
    () =>
        ({playing: 'success', paused: 'warning', warn: 'warning', stale: 'danger', error: 'danger', idle: 'secondary'})[
            props.status.tone
        ],
);
const needsRelink = computed(() => props.control.health.link === 'relink_required' || props.status.kind === 'relink');
const updated = computed(() => (props.control.health.player.connected === true ? 'live' : props.status.age.words));
const polling = computed(() => ({off: 'off', on: 'on', backup: 'backup'})[props.control.health.polling]);
const notify = inject(notifyKey, () => undefined);
const checking = ref(false);
const timers: ReturnType<typeof setTimeout>[] = [];

async function checkNow(): Promise<void> {
    if (checking.value) {
        return;
    }
    checking.value = true;
    try {
        await refreshPlayback(props.code);
        timers.push(setTimeout(() => reloadDashboard(['control']), 2000));
        timers.push(setTimeout(() => (checking.value = false), 4000));
    } catch (failure) {
        notify(errorCode(failure).message);
        checking.value = false;
    }
}

onBeforeUnmount(() => timers.forEach(clearTimeout));

const bannerImage = computed(() => props.state.now?.album?.image_url ?? null);
const wham = computed(() => isWhamageddon(props.state.now));
</script>

<template>
    <div data-test="control-room">
        <NowPlayingBackdrop :image="bannerImage" :wham="wham" class="py-4 border-bottom border-primary">
            <div class="container-fluid px-4">
                <div class="band-head" data-test="band-head">
                    <h1><b>Dashboard</b> &middot; {{ partyName }}</h1>
                    <div class="mini" role="status" aria-live="polite" data-test="status-line">
                        <span class="mini-state sepd" data-test="status-state"
                            ><span class="mini-dot" :class="`is-${dotTone}`" aria-hidden="true"></span
                            ><b>{{ status.headline }}</b></span
                        >
                        <span class="sepd" data-test="status-updated">Updated {{ updated }}</span>
                        <span class="sepd" :class="{warn: needsRelink}" data-test="status-link">{{
                            needsRelink ? 'Re-link needed' : 'Spotify connected'
                        }}</span>
                        <span class="tail"
                            ><span data-test="status-polling">Polling {{ polling }}</span
                            ><span v-if="checking" class="visually-hidden" data-test="status-checking"
                                >Checking&hellip;</span
                            ><button
                                v-if="canControl"
                                type="button"
                                class="mini-refresh"
                                aria-label="Check Spotify now"
                                title="Check Spotify now"
                                :disabled="checking"
                                data-test="status-refresh"
                                @click="checkNow"
                            >
                                <i
                                    class="ti ti-refresh"
                                    :class="{'is-spinning': checking}"
                                    aria-hidden="true"
                                ></i></button
                        ></span>
                    </div>
                    <span class="code" data-test="band-code"
                        >Join code <b>{{ code }}</b></span
                    >
                </div>
                <div class="row g-4 align-items-stretch">
                    <div class="col-xl-7 col-lg-6">
                        <PlayerUnit
                            :code="code"
                            :state="state"
                            :control="control"
                            :status="status"
                            :can-control="canControl"
                            :can-start="canStart"
                            :my-rating="myRating"
                            :connected="connected"
                        />
                    </div>
                    <div class="col-xl-5 col-lg-6">
                        <UpNextDeck
                            v-if="showDeck"
                            :code="code"
                            :items="upNext"
                            :total="total"
                            :queue-url="queueUrl"
                            :can-moderate="canModerate"
                            @delete="emit('delete', $event)"
                        />
                        <StartPlaybackPanel
                            v-else
                            :code="code"
                            :host="host"
                            :start="control.start"
                            :status="status"
                            :web-player-url="links.webPlayer"
                            :relink-url="links.relink"
                            :playing-from-label="control.playingFrom.label"
                            :can-control="canControl"
                            :can-start="canStart"
                        />
                    </div>
                </div>
            </div>
        </NowPlayingBackdrop>
    </div>
</template>

<style scoped>
.band-head {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 16px;
    margin: 0 0 22px;
}
.band-head .mini {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 8px;
    margin-inline-start: auto;
    margin-inline-end: 4px;
    font-size: 0.75rem;
    color: var(--mp-deck-muted);
}
.mini b {
    color: var(--mp-deck-text);
    font-weight: 600;
}
.mini-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-inline-end: 5px;
    border-radius: 50%;
    vertical-align: 1px;
    background: var(--mp-deck-muted);
}
.mini-dot.is-success {
    background: var(--tblr-success);
}
.mini-dot.is-warning {
    background: var(--tblr-warning);
}
.mini-dot.is-danger {
    background: var(--tblr-danger);
}
.mini .sepd::after {
    content: '\00b7';
    margin-inline-start: 8px;
    opacity: 0.6;
}
.mini .tail {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}
.mini-refresh {
    display: inline-grid;
    place-items: center;
    width: 22px;
    height: 22px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--mp-deck-muted);
    font-size: 0.9rem;
    cursor: pointer;
}
.mini-refresh:hover:not(:disabled) {
    background: var(--mp-deck-raised);
    color: var(--mp-deck-text);
}
.mini-refresh:focus-visible {
    outline: 2px solid var(--mp-deck-focus);
    outline-offset: 2px;
}
.mini-refresh:disabled {
    cursor: default;
}
.mini-refresh .is-spinning {
    animation: mini-spin 1s linear infinite;
}
@keyframes mini-spin {
    to {
        transform: rotate(360deg);
    }
}
@media (prefers-reduced-motion: reduce) {
    .mini-refresh .is-spinning {
        animation: none;
        opacity: 0.6;
    }
}
.mini .warn {
    color: var(--mp-deck-accent-warn);
}
.band-head h1 {
    margin: 0;
    font-size: 1rem;
    font-weight: 500;
    color: var(--mp-deck-muted);
    letter-spacing: 0;
}
.band-head h1 b {
    color: var(--mp-deck-text);
    font-weight: 650;
}
.band-head .code {
    font-size: 0.8125rem;
    color: var(--mp-deck-muted);
    white-space: nowrap;
}
.band-head .code b {
    color: var(--mp-deck-text);
    letter-spacing: 0.1em;
}
</style>
