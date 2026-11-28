<script setup lang="ts">
import {computed} from 'vue';
import VoteControl from '@/components/VoteControl.vue';
import type {LinkTarget, TrackAnnotation, TrackDecoration} from '@/types';

const props = withDefaults(
    defineProps<{
        track: TrackAnnotation;
        canDownvote?: boolean;
        requesting?: boolean;
        needsApproval?: boolean;
        awaitingApproval?: boolean;
        hideActions?: boolean;
        compact?: boolean;
        scoreOnly?: boolean;
        removable?: boolean;
        scheduledLabel?: string;
        fallbackName?: string;
        trackNumber?: number;
        decoration?: TrackDecoration;
        albumRoute?: (id: string) => LinkTarget;
        artistRoute?: (id: string) => LinkTarget;
    }>(),
    {
        canDownvote: false,
        requesting: false,
        needsApproval: false,
        awaitingApproval: false,
        hideActions: false,
        compact: false,
        scoreOnly: false,
        removable: false,
        scheduledLabel: undefined,
        fallbackName: undefined,
        trackNumber: undefined,
    },
);

const emit = defineEmits<{
    request: [track: TrackAnnotation];
    vote: [track: TrackAnnotation, value: -1 | 0 | 1];
    withdraw: [track: TrackAnnotation];
    remove: [track: TrackAnnotation];
}>();

const href = (target: LinkTarget): string => (typeof target === 'string' ? target : target.url);

const duration = computed(() => {
    const totalSeconds = Math.floor(props.track.duration_ms / 1000);
    const seconds = totalSeconds % 60;

    return `${Math.floor(totalSeconds / 60)}:${seconds < 10 ? '0' : ''}${seconds}`;
});

const isAwaiting = computed(() => props.awaitingApproval || props.track.awaiting_approval === true);
const vote = computed(() => props.track.queue.vote ?? 0);
const activeDecoration = computed(() => props.decoration ?? props.track.decoration ?? undefined);
const displayName = computed(() => activeDecoration.value?.displayName ?? props.track.name);
const canRequest = computed(() => props.track.eligibility.allowed && !props.requesting);
const flagged = computed(() => props.needsApproval || props.track.eligibility.outcome === 'flag');
const requestLabel = computed(() => (flagged.value ? 'Request approval' : 'Add'));

const scoreText = computed(
    () => `${props.track.queue.score} ${Math.abs(props.track.queue.score) === 1 ? 'vote' : 'votes'}`,
);
const castVote = (value: -1 | 0 | 1): void => emit('vote', props.track, value);
</script>

<template>
    <div
        class="list-group-item"
        :class="[activeDecoration?.class, {'py-2': compact}]"
        :style="activeDecoration?.accent ? {borderLeft: `4px solid ${activeDecoration.accent}`} : undefined"
        data-test="track-row"
    >
        <div class="row align-items-center" :class="compact ? 'g-3' : 'g-2'">
            <div v-if="trackNumber !== undefined" class="col-auto track-number" data-test="track-number">
                {{ trackNumber }}
            </div>
            <div v-else class="col-auto">
                <component
                    :is="albumRoute ? 'a' : 'span'"
                    :href="albumRoute ? href(albumRoute(track.album.id)) : undefined"
                    data-test="track-art"
                >
                    <img
                        v-if="track.album.image_url"
                        :src="track.album.image_url"
                        :title="track.album.name"
                        :alt="track.album.name"
                        loading="lazy"
                        decoding="async"
                        class="rounded"
                        :class="{'track-art-compact': compact}"
                        :width="compact ? undefined : 60"
                        :height="compact ? undefined : 60"
                    />
                </component>
            </div>
            <div class="col track-main">
                <div>
                    <span :class="{'fw-medium': compact}" data-test="track-name">{{ displayName }}</span>
                    <span v-if="track.explicit" class="badge bg-secondary ms-1" data-test="explicit-badge"
                        >Explicit</span
                    >
                    <span v-if="activeDecoration?.label" class="badge bg-azure-lt ms-1" data-test="decoration-label">{{
                        activeDecoration.label
                    }}</span>
                </div>
                <div class="text-secondary" data-test="track-artists">
                    <template v-for="(artist, index) in track.artists" :key="artist.id">
                        <template v-if="index > 0">, </template>
                        <a v-if="artistRoute" :href="href(artistRoute(artist.id))">{{ artist.name }}</a>
                        <template v-else>{{ artist.name }}</template>
                    </template>
                    <span v-if="compact" class="d-md-none" data-test="track-album-inline">
                        · {{ track.album.name }}</span
                    >
                </div>
                <div
                    v-if="trackNumber === undefined"
                    class="text-secondary"
                    :class="{'d-none': compact}"
                    data-test="track-album"
                >
                    <a v-if="albumRoute" :href="href(albumRoute(track.album.id))">{{ track.album.name }}</a>
                    <template v-else>{{ track.album.name }}</template>
                </div>
                <div v-if="scheduledLabel" class="text-info" data-test="scheduled-time">
                    <i class="icon ti ti-clock"></i>
                    Scheduled for {{ scheduledLabel }}
                </div>
                <div class="text-muted">
                    <template v-if="track.queue.in_queue">
                        <template v-if="track.queue.requested_by_you">
                            Requested by <b>you</b
                            ><template v-if="track.queue.requested_ago"> · {{ track.queue.requested_ago }}</template>
                        </template>
                        <template v-else-if="track.queue.requested_by"
                            >Requested by {{ track.queue.requested_by }}</template
                        >
                        <template v-else>{{ fallbackName ?? 'From Fallback Playlist' }}</template>
                    </template>
                    <span v-else-if="!track.eligibility.allowed && !isAwaiting" class="text-warning" data-test="reason">
                        <i class="icon ti ti-alert-triangle"></i>
                        {{ track.eligibility.reason }}
                    </span>
                    <span v-else-if="isAwaiting" data-test="awaiting-approval">Awaiting approval</span>
                    <span v-else-if="flagged" data-test="needs-approval">Needs approval</span>
                </div>
                <slot name="decoration" />
            </div>
            <div class="col-auto text-secondary" :class="{'d-none d-md-block small': compact}">{{ duration }}</div>
            <div
                v-if="track.queue.in_queue || !hideActions"
                class="col-auto track-actions"
                :class="{compact}"
                data-test="track-actions"
            >
                <div
                    v-if="track.queue.in_queue"
                    class="d-flex flex-nowrap justify-content-center align-items-center gap-1"
                    data-test="queue-state"
                >
                    <span v-if="scoreOnly" class="text-muted" data-test="score">{{ scoreText }}</span>
                    <VoteControl
                        v-else
                        :score="track.queue.score"
                        :vote="vote"
                        :can-downvote="canDownvote"
                        :label="displayName"
                        @vote="castVote"
                    />
                    <button
                        v-if="removable"
                        type="button"
                        class="btn btn-sm btn-ghost-danger btn-icon remove-button"
                        :aria-label="`Remove ${displayName}`"
                        data-test="remove"
                        @click="emit('remove', track)"
                    >
                        <i class="icon ti ti-x"></i>
                    </button>
                </div>
                <template v-else>
                    <button
                        v-if="isAwaiting"
                        type="button"
                        class="btn btn-outline-secondary w-100"
                        :class="{'btn-compact': compact}"
                        data-test="withdraw"
                        @click="emit('withdraw', track)"
                    >
                        Withdraw
                    </button>
                    <button
                        v-else
                        type="button"
                        class="btn btn-primary w-100"
                        :class="{'btn-compact': compact}"
                        :disabled="!canRequest"
                        data-test="request"
                        @click="emit('request', track)"
                    >
                        <i class="icon ti ti-music-plus"></i>
                        {{ requestLabel }}
                    </button>
                </template>
            </div>
        </div>
    </div>
</template>

<style scoped>
.track-number {
    width: 2.5rem;
    color: var(--tblr-secondary);
    font-variant-numeric: tabular-nums;
    text-align: center;
}

.track-main {
    min-width: 0;
    overflow-wrap: anywhere;
}

.track-actions {
    width: 8rem;
    flex-shrink: 0;
}

.track-actions.compact {
    width: 7.5rem;
}

@media (pointer: coarse) {
    .track-actions,
    .track-actions.compact {
        width: auto;
        min-width: 7.5rem;
    }
}

.track-art-compact {
    width: 48px;
    height: 48px;
    object-fit: cover;
}

.remove-button {
    min-width: 28px;
    min-height: 28px;
}

.whamageddon {
    padding-top: 2rem;
}

.whamageddon::before {
    content: 'Whamageddon!';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    box-sizing: border-box;
    padding: 0.25rem 1rem;
    background-color: #990000;
    color: #fff;
    font-size: 0.8125rem;
    font-weight: 700;
    text-align: center;
    text-transform: uppercase;
}

@media (pointer: coarse) {
    .remove-button {
        min-width: 44px;
        min-height: 44px;
    }
}

.btn-compact {
    min-height: 44px;
    padding-inline: 0.8rem;
}

@media (min-width: 768px) {
    .track-art-compact {
        width: 44px;
        height: 44px;
    }
}
</style>
