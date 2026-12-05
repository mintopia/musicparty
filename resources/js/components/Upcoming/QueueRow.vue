<script setup lang="ts">
import RollingNumber from '@/components/RollingNumber.vue';
import VoteControl from '@/components/VoteControl.vue';
import WhamSnow from '@/components/WhamSnow.vue';
import {formatPlaysAt} from '@/lib/dateFormat';
import {formatMs} from '@/lib/dashboard';
import {
    isWhamageddon,
    legacyAccentStyle,
    legacyFallbackName,
    legacyRowClasses,
    nextWhamageddonBump,
    whamageddonName,
} from '@/lib/decoration';
import {show as showRequest} from '@/routes/parties/songs';
import {computed} from 'vue';
import type {LegacyArtist, LegacyUpcomingSong} from '@/types';

const props = defineProps<{
    song: LegacyUpcomingSong;
    position: number;
    party: string;
    timezone: string;
    canManage: boolean;
    canDownvote: boolean;
    isMine: boolean;
    failed: boolean;
    menuOpen: boolean;
}>();

// TransitionGroup forces its row components to update on every parent render, so the template is
// memoised (v-memo) on everything it reads. Songs are replaced, never mutated, so the reference is enough.
const emit = defineEmits<{
    vote: [value: number];
    schedule: [event?: MouseEvent];
    remove: [];
    toggleMenu: [id: number];
}>();

const canWithdraw = computed(
    () => props.isMine && !props.canManage && !props.song.others_voted && !props.song.queued_at,
);
const wham = computed(() => isWhamageddon(props.song));
const nextBump = computed(() => nextWhamageddonBump(props.timezone, new Date(), props.song.decoration));

const playsAt = computed(() =>
    props.song.scheduled_for ? formatPlaysAt(props.song.scheduled_for, props.timezone) : '',
);

const name = legacyFallbackName(props.song);
const customFallbackName =
    name === null || name === 'Fallback Track' || name === 'From fallback playlist' ? null : name;

function combineArtists(artists: LegacyArtist[] | undefined): string {
    return (artists ?? []).map((artist) => artist.name).join(', ');
}
</script>

<template>
    <div
        v-memo="[song, position, party, timezone, canManage, canDownvote, isMine, failed, menuOpen]"
        class="list-group-item mp-qrow"
        :class="[
            {'is-mine': isMine, 'mp-failed': failed, 'wham-row': wham, 'menu-open': menuOpen},
            ...legacyRowClasses(song)
                .split(' ')
                .filter((c) => !['row', 'g-2', 'align-items-center'].includes(c)),
        ]"
        :style="legacyAccentStyle(song)"
        :data-flip-key="song.id"
        data-handoff="queue-row"
        :data-song-id="song.id"
        data-test="track-row"
    >
        <WhamSnow v-if="wham" light />
        <div class="q-pos" aria-hidden="true"><RollingNumber :value="position" /></div>
        <div class="q-art">
            <img
                data-handoff="queue-art"
                :src="song.album.image_url"
                :title="song.album.name"
                :alt="song.album.name"
                class="rounded"
                width="48"
                height="48"
                loading="lazy"
                decoding="async"
            />
        </div>
        <div class="q-main">
            <div class="q-title">
                <span v-if="wham" class="wham-word" data-test="wham-word">{{ whamageddonName(song) }}</span>
                <span v-else>{{ song.name }}</span>
                <span v-if="song.held" :class="wham ? 'wham-tag' : 'badge bg-yellow-lt'" data-test="held-request"
                    >Held</span
                >
                <span v-if="isMine" :class="wham ? 'wham-tag' : 'badge bg-blue-lt'" data-test="your-request">You</span>
                <span
                    v-if="song.decoration?.label"
                    :class="wham ? 'wham-tag' : 'badge bg-azure-lt'"
                    data-test="decoration-label"
                    >{{ song.decoration.label }}</span
                >
                <span
                    v-if="song.scheduled_for"
                    class="plays-at"
                    data-test="scheduled-time"
                    :title="`Plays at ${playsAt}`"
                    ><i class="icon ti ti-calendar-time"></i>Plays at {{ playsAt }}</span
                >
            </div>
            <div v-if="wham" class="wham-sub">
                <b data-test="wham-track">{{ song.name }}</b>
                <span> &middot; {{ combineArtists(song.artists) }}</span>
            </div>
            <div v-if="wham" class="wham-info" data-test="wham-info">
                <span>Climbs every hour</span> &middot; <span>next at {{ nextBump }}</span>
            </div>
            <div v-else class="q-by">
                {{ combineArtists(song.artists) }}
                <span class="q-length-inline"> &middot; {{ formatMs(song.length) }}</span>
                <div class="q-requester" data-test="requester">
                    <template v-if="isMine">Requested by <b>you</b></template>
                    <template v-else-if="song.user"
                        >Requested by <b>{{ song.user }}</b></template
                    >
                    <template v-else-if="customFallbackName">{{ customFallbackName }}</template>
                    <span v-else class="mp-credit" data-test="fallback-credit">
                        <i class="icon ti ti-playlist"></i>From the party&rsquo;s fallback playlist
                    </span>
                </div>
            </div>
        </div>
        <div class="q-len text-secondary">{{ formatMs(song.length) }}</div>
        <div class="q-votes">
            <VoteControl
                class="mp-vote-pill"
                :score="song.score"
                :vote="song.vote"
                :can-downvote="canDownvote"
                :label="song.name"
                :prominent="wham"
                @vote="(value) => emit('vote', value)"
            />
        </div>
        <div v-if="canWithdraw" class="q-manage">
            <button
                type="button"
                class="btn btn-icon btn-ghost-secondary rm"
                :aria-label="`Withdraw ${song.name}`"
                title="Withdraw your request"
                data-test="withdraw"
                @click="emit('remove')"
            >
                <i class="icon ti ti-x"></i>
            </button>
        </div>
        <div v-if="canManage" class="q-manage">
            <button
                type="button"
                class="btn btn-icon btn-ghost-secondary sched"
                :class="{'is-set': song.scheduled_for}"
                :aria-label="`${song.scheduled_for ? 'Change schedule for' : 'Schedule'} ${song.name}`"
                :title="song.scheduled_for ? 'Change schedule' : 'Schedule'"
                data-test="schedule"
                @click="emit('schedule', $event)"
            >
                <i class="icon ti ti-calendar-clock"></i>
            </button>
            <button
                type="button"
                class="btn btn-icon btn-ghost-secondary rm"
                :aria-label="`Remove ${song.name}`"
                title="Remove from queue"
                data-test="remove"
                @click="emit('remove')"
            >
                <i class="icon ti ti-trash"></i>
            </button>
        </div>
        <div v-if="canManage" class="q-menu" @click.stop>
            <button
                type="button"
                class="btn btn-icon btn-ghost-secondary"
                :aria-label="`Actions for ${song.name}`"
                aria-haspopup="true"
                :aria-expanded="menuOpen"
                data-test="actions"
                @click="emit('toggleMenu', song.id)"
            >
                <i class="icon ti ti-dots-vertical"></i>
            </button>
            <div v-if="menuOpen" class="dropdown-menu show" data-test="actions-menu">
                <button type="button" class="dropdown-item" data-test="schedule-menu" @click="emit('schedule')">
                    <i class="icon ti ti-calendar-clock me-2"></i>
                    <span class="q-menu-text">
                        <span>{{ song.scheduled_for ? 'Change schedule' : 'Schedule' }}</span>
                        <small class="text-secondary">Pick a day and time for it to play</small>
                    </span>
                </button>
                <a :href="showRequest({party, song: song.id}).url" class="dropdown-item" data-test="view-request">
                    <i class="icon ti ti-external-link me-2"></i>
                    <span class="q-menu-text">
                        <span>View request</span>
                        <small class="text-secondary">Open its detail page</small>
                    </span>
                </a>
                <button type="button" class="dropdown-item text-danger" data-test="remove-menu" @click="emit('remove')">
                    <i class="icon ti ti-trash me-2"></i>
                    <span class="q-menu-text">
                        <span>Remove from queue</span>
                        <small class="text-secondary">Guests can request it again</small>
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.list-group-flush > .mp-qrow.wham-row {
    grid-template-columns: 2ch 72px minmax(0, 1fr) auto auto;
    grid-template-areas: 'pos art main votes manage';
    gap: 6px var(--mp-space-4);
    padding: var(--mp-space-4) 18px;
    margin-block: var(--mp-space-2);
    border: 0;
    border-radius: var(--mp-radius-tile);
    background: linear-gradient(100deg, var(--wham-from), var(--wham-to));
    color: #fff;
    position: relative;
    isolation: isolate;
}

.wham-row .q-pos {
    color: rgba(255, 255, 255, 0.8);
}

.wham-row .q-art img {
    inline-size: 72px;
    block-size: 72px;
    box-shadow: 0 0 0 2px var(--mp-stage-strong);
}

.wham-row .q-len {
    display: none;
}

.wham-row .wham-word {
    font-size: 1.1rem;
}

.wham-sub {
    margin-block-start: var(--mp-space-1);
    color: #fff;
}

.wham-sub b {
    font-weight: 600;
}

.wham-sub span {
    color: rgba(255, 255, 255, 0.88);
}

.wham-info {
    margin-block-start: 6px;
    font-size: 0.875rem;
    color: rgba(255, 255, 255, 0.92);
}

.wham-info span {
    white-space: nowrap;
}

.wham-row .plays-at {
    background: var(--mp-deck-raised-hover);
    color: #fff;
}

.wham-row .q-votes :deep(.vote-control) {
    background: transparent;
    gap: var(--mp-space-3) !important;
    padding: 0;
}

.wham-row .q-votes :deep(.vote-score) {
    font-size: 2.25rem;
    font-weight: 800;
    line-height: 1;
    color: #fff;
}

.wham-row .q-votes :deep(.vote-button) {
    color: #fff;
}

.wham-row .q-votes :deep(.vote-button:not(.vote-down-prominent)) {
    inline-size: 44px;
    block-size: 44px;
    border: 1.5px solid rgba(255, 255, 255, 0.7);
    border-radius: 50%;
    padding: 0;
}

.wham-row .q-votes :deep(.vote-button:not(.vote-down-prominent) .icon) {
    margin: 0;
    inline-size: 1em;
    block-size: 1em;
    line-height: 1;
}

.wham-row .q-votes :deep(.vote-button .icon) {
    color: inherit !important;
}

.wham-row .q-votes :deep(.vote-down-prominent) {
    min-block-size: 52px;
    padding: 0 20px 0 var(--mp-space-4);
    gap: 0.5em;
    border: 0;
    border-radius: var(--mp-radius-pill);
    background: #fff;
    color: var(--wham-ink);
    font-weight: 700;
    font-size: 1rem;
    box-shadow: 0 2px 0 rgba(0, 0, 0, 0.25);
}

.wham-row .q-votes :deep(.vote-down-prominent .icon) {
    font-size: 1.5rem;
}

.wham-row .q-votes :deep(.vote-button:focus-visible),
.wham-row .btn:focus-visible {
    outline: 3px solid #fff;
    outline-offset: 2px;
    box-shadow: none;
}

.wham-row .q-votes :deep(.vote-down-prominent:focus-visible) {
    outline-color: #fff;
    box-shadow: 0 0 0 5px var(--wham-ink);
}

.wham-row .q-manage {
    border-inline-start-color: rgba(255, 255, 255, 0.35);
}

.wham-row .q-manage .btn,
.wham-row .q-menu > .btn {
    color: #fff;
}

.wham-row .q-manage .btn.sched.is-set {
    color: #fff;
    background: var(--mp-deck-raised-hover);
}

.wham-row .q-manage .btn:hover,
.wham-row .q-menu > .btn:hover {
    background: rgba(255, 255, 255, 0.16);
}

.mp-qrow {
    display: grid;
    grid-template-columns: 2ch 48px minmax(0, 1fr) auto auto auto;
    grid-template-areas: 'pos art main len votes manage';
    align-items: center;
    gap: var(--mp-space-2) 14px;
    padding: 10px var(--mp-space-3);
}

/* Skip layout and paint for rows far below the fold. The first rows are named for the track hand-off view
   transition, and an open action menu overflows the row, which paint containment would clip. The
   placeholder heights are the measured rest heights; `auto` replaces them with the real one once rendered. */
.mp-qrow:nth-child(n + 13):not(.menu-open) {
    content-visibility: auto;
    contain-intrinsic-size: auto 84px;
}

.q-pos {
    grid-area: pos;
    text-align: end;
    color: var(--tblr-secondary-color);
    font-size: 0.8125rem;
    font-variant-numeric: tabular-nums;
}

.q-pos :deep(.rolling-number.is-rolling) {
    justify-items: end;
}

.q-art {
    grid-area: art;
}

.q-art img {
    inline-size: 48px;
    block-size: 48px;
    object-fit: cover;
    border-radius: 8px;
}

.q-main {
    grid-area: main;
    min-width: 0;
    overflow-wrap: anywhere;
}

.q-title {
    font-weight: 600;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
}

.q-by {
    font-size: 0.875rem;
    color: var(--tblr-secondary-color);
}

.q-by b {
    color: var(--tblr-body-color);
    font-weight: 600;
}

.mp-credit {
    display: inline-flex;
    align-items: center;
    gap: 0.35em;
}

.q-length-inline {
    display: none;
}

.q-len {
    grid-area: len;
    font-size: 0.8125rem;
    font-variant-numeric: tabular-nums;
}

.q-votes {
    grid-area: votes;
}

.q-votes :deep(.vote-button) {
    min-width: 44px;
    min-height: 44px;
}

.q-votes :deep(.vote-button .icon) {
    font-size: 1.375rem;
}

.q-votes :deep(.vote-score) {
    font-weight: 600;
    min-width: 2ch;
}

.q-manage {
    grid-area: manage;
    align-self: stretch;
    display: flex;
    align-items: center;
    margin-inline-start: var(--mp-space-1);
    padding-inline-start: var(--mp-space-4);
    border-inline-start: 1px solid var(--tblr-border-color);
}

.plays-at {
    display: inline-flex;
    align-items: center;
    gap: var(--mp-space-1);
    padding: 1px var(--mp-space-2);
    border-radius: var(--mp-radius-pill);
    font-size: 0.75rem;
    font-weight: 600;
    background: color-mix(in oklab, var(--tblr-yellow) 22%, var(--tblr-bg-surface));
    color: color-mix(in oklab, var(--tblr-yellow) 45%, var(--tblr-body-color));
}

.q-manage .btn.sched.is-set {
    color: var(--tblr-yellow);
}

.q-manage .btn,
.q-menu .btn {
    min-width: 44px;
    min-height: 44px;
}

.q-manage .btn .icon {
    font-size: 1.25rem;
}

.q-manage .btn.rm:hover {
    color: var(--tblr-danger);
    background: color-mix(in oklab, var(--tblr-danger) 10%, transparent);
}

.q-menu {
    grid-area: menu;
    display: none;
    position: relative;
    align-self: start;
}

.q-menu .dropdown-menu {
    inset: 100% 0 auto auto;
    min-width: 15rem;
    z-index: 5;
}

.q-menu .dropdown-item {
    display: flex;
    align-items: flex-start;
    min-height: 44px;
}

.q-menu-text {
    display: flex;
    flex-direction: column;
}

.mp-qrow.mp-failed {
    box-shadow: inset 4px 0 0 var(--tblr-danger);
}

@media (max-width: 575px) {
    .mp-qrow:nth-child(n + 13):not(.menu-open) {
        contain-intrinsic-size: auto 138px;
    }

    .mp-qrow {
        grid-template-columns: 48px minmax(0, 1fr) auto;
        grid-template-areas:
            'art main menu'
            'art votes votes';
        gap: var(--mp-space-1) var(--mp-space-3);
        padding: var(--mp-space-3) 10px;
    }

    .list-group-flush > .mp-qrow.wham-row {
        grid-template-columns: 64px minmax(0, 1fr) auto;
        grid-template-areas:
            'art main menu'
            'votes votes votes';
        padding: 14px;
        gap: 10px var(--mp-space-3);
    }

    .wham-row .q-art img {
        inline-size: 64px;
        block-size: 64px;
    }

    .wham-row .wham-word {
        font-size: 1rem;
    }

    .wham-row .q-votes {
        justify-self: stretch;
        margin-inline-start: 0;
    }

    .wham-row .q-votes :deep(.vote-control) {
        inline-size: auto;
        justify-content: space-between;
    }

    .wham-row .q-votes :deep(.vote-down-prominent) {
        flex: 1;
    }

    .q-pos,
    .q-len,
    .q-manage {
        display: none;
    }

    .q-menu {
        display: block;
    }

    .q-length-inline {
        display: inline;
    }

    .q-votes {
        justify-self: start;
        margin-inline-start: -4px;
    }

    .q-votes :deep(.vote-control) {
        inline-size: fit-content;
        justify-content: flex-start;
    }
}
</style>
