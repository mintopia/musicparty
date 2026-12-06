<script setup lang="ts">
import {computed, ref} from 'vue';
import PlaybackProgress from '@/components/PlaybackProgress.vue';
import RateControl from '@/components/RateControl.vue';
import type {RatingValue} from '@/composables/useRating';
import {combineArtists} from '@/lib/artists';
import {isWhamageddon, whamageddonName} from '@/lib/decoration';
import type {LegacyPartyState} from '@/types';

const props = withDefaults(
    defineProps<{
        state: LegacyPartyState;
        connected: boolean;
        paused: boolean;
        hasLength: boolean;
        progressPercent: number;
        elapsedLabel: string;
        totalLabel: string;
        score: number | null | undefined;
        pressed: RatingValue;
        yours?: boolean;
        listenUrl?: string | null;
    }>(),
    {yours: false, listenUrl: null},
);

defineEmits<{rate: [value: RatingValue]}>();

const artUrl = computed(() => props.state.now?.album?.image_url ?? null);
const failedArt = ref<string | null>(null);
const showArt = computed(() => artUrl.value !== null && artUrl.value !== '' && failedArt.value !== artUrl.value);
const artists = computed(() => combineArtists(props.state.now?.artists));
const wham = computed(() => isWhamageddon(props.state.now));
const isCurrentTrack = computed(
    () =>
        props.state.current !== null &&
        props.state.now !== null &&
        props.state.current.provider_track_id === props.state.now.provider_track_id,
);
</script>

<template>
    <div
        v-if="state.now !== null && wham"
        class="wham-stage"
        :class="{'has-status': !connected || paused}"
        data-test="wham-takeover"
    >
        <div class="wham-word" data-test="wham-word">{{ whamageddonName(state.now) }}</div>
        <div class="wham-out">Everyone listening is out.</div>
        <div class="wham-track">
            <img
                v-if="showArt"
                :src="artUrl ?? undefined"
                alt=""
                width="72"
                height="72"
                decoding="async"
                @error="failedArt = artUrl"
            />
            <div>
                <b :title="state.now.name" data-test="now-name">{{ state.now.name }}</b>
                <span>{{ artists }}</span>
            </div>
        </div>
        <div class="wham-foot">
            <div v-if="hasLength" class="player-progress" data-test="progress-row">
                <span class="player-time">{{ elapsedLabel }}</span>
                <PlaybackProgress class="player-bar" :class="{paused}" :percent="progressPercent" />
                <span class="player-time end">{{ totalLabel }}</span>
            </div>
            <RateControl
                v-if="state.current"
                class="wham-rate"
                :rating="score"
                :pressed="pressed"
                @rate="$emit('rate', $event)"
            />
        </div>
    </div>
    <div
        v-else-if="state.now !== null"
        class="player-main"
        :class="{'has-status': !connected || paused, 'pill-wide': !connected}"
    >
        <img
            v-if="showArt"
            class="player-art"
            data-handoff="now-art"
            :src="artUrl ?? undefined"
            alt=""
            width="168"
            height="168"
            decoding="async"
            @error="failedArt = artUrl"
        />
        <div v-else class="player-art player-art-blank mp-art-blank" data-handoff="now-art" data-test="art-blank">
            <i class="ti ti-vinyl" aria-hidden="true"></i>
        </div>
        <div class="player-text">
            <div class="player-title" data-handoff="now-title" :title="state.now.name" data-test="now-name">
                {{ state.now.name }}
            </div>
            <p class="player-artists" data-handoff="now-artists" :title="artists">{{ artists }}</p>
            <p v-if="state.now.album?.name" class="player-album" data-handoff="now-album" :title="state.now.album.name">
                {{ state.now.album.name }}
            </p>
        </div>
        <div v-if="hasLength" class="player-progress" data-handoff="now-progress" data-test="progress-row">
            <span class="player-time">{{ elapsedLabel }}</span>
            <PlaybackProgress class="player-bar" :class="{paused}" :percent="progressPercent" />
            <span class="player-time end">{{ totalLabel }}</span>
        </div>
        <div class="player-bottom" data-handoff="now-by">
            <span v-if="isCurrentTrack && yours" class="player-by" data-test="requested-by">
                <span class="mp-yours-pill" data-bs-theme="dark">
                    <i class="ti ti-user-check" aria-hidden="true"></i>Your request
                </span>
            </span>
            <span v-else-if="isCurrentTrack" class="player-by" data-test="requested-by">
                <template v-if="state.current?.user">
                    Requested by <b>{{ state.current.user }}</b>
                </template>
                <template v-else>From fallback playlist</template>
            </span>
            <span v-else class="player-by"></span>
            <a
                v-if="listenUrl"
                class="player-listen d-none d-sm-inline-flex"
                :href="listenUrl"
                target="_blank"
                rel="noopener noreferrer"
                data-test="listen-link"
            >
                <i class="ti ti-headphones" aria-hidden="true"></i>Listen along
            </a>
            <RateControl v-if="state.current" :rating="score" :pressed="pressed" @rate="$emit('rate', $event)" />
        </div>
    </div>
</template>

<style scoped>
.wham-stage {
    padding: 26px var(--mp-space-5) var(--mp-space-2);
    text-align: center;
}

.wham-stage .wham-word {
    font-size: clamp(1.75rem, 8vw, 2.75rem);
    white-space: nowrap;
}

.wham-out {
    margin-block-start: 10px;
    font-size: 1.25rem;
    font-weight: 650;
    color: #fff;
}

.wham-track {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14px;
    margin-block-start: 18px;
    text-align: start;
}

.wham-track img {
    inline-size: 72px;
    block-size: 72px;
    border-radius: var(--mp-radius);
    object-fit: cover;
    box-shadow:
        0 0 0 2px var(--mp-stage-strong),
        0 8px 20px rgba(0, 0, 0, 0.35);
}

.wham-track b {
    display: block;
    color: #fff;
    font-size: 1rem;
    font-weight: 650;
}

.wham-track span {
    color: var(--mp-stage-strong);
    font-size: 0.875rem;
}

.wham-foot {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 14px 0 var(--mp-space-4);
    --playback-progress-height: 4px;
    --playback-progress-track: rgba(255, 255, 255, 0.28);
    --playback-progress-fill-color: #fff;
}

.wham-foot .player-progress {
    flex: 1;
    display: flex;
    align-items: center;
    gap: 10px;
    min-inline-size: 0;
}

.wham-rate {
    --rate-bg: rgba(0, 0, 0, 0.28);
}

@media (max-width: 575px) {
    .wham-stage {
        padding: 20px var(--mp-space-3) 6px;
    }

    .wham-stage.has-status {
        padding-block-start: 44px;
    }

    .wham-out {
        font-size: 1.0625rem;
    }

    .wham-track img {
        inline-size: 56px;
        block-size: 56px;
    }
}

.player-main {
    display: grid;
    grid-template-columns: var(--art) minmax(0, 1fr);
    grid-template-rows: 1fr auto auto;
    column-gap: 20px;
    padding: 20px 20px var(--mp-space-4);
}

.player-art {
    grid-column: 1;
    grid-row: 1 / span 3;
    display: block;
    inline-size: var(--art);
    block-size: var(--art);
    border-radius: var(--mp-radius);
    box-shadow: var(--mp-sleeve-shadow);
    object-fit: cover;
}

.player-art-blank {
    font-size: calc(var(--art) * 0.33);
}

.player-text {
    grid-column: 2;
    grid-row: 1;
    min-inline-size: 0;
}

.player-title {
    margin: 0;
    font-size: 26px;
    font-weight: 650;
    letter-spacing: -0.01em;
    line-height: 1.2;
    color: #fff;
    overflow-wrap: anywhere;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.has-status .player-title {
    padding-inline-end: 72px;
}

.pill-wide .player-title {
    padding-inline-end: 120px;
}

.player-title,
.player-artists,
.player-album {
    inline-size: fit-content;
    max-inline-size: 100%;
}

.player-artists,
.player-album {
    margin: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.player-artists {
    margin-block-start: var(--mp-space-1);
    font-size: 16px;
    color: rgba(255, 255, 255, 0.88);
}

.player-album {
    margin-block-start: 2px;
    font-size: 13px;
    color: rgba(255, 255, 255, 0.62);
}

.player-progress {
    display: flex;
    align-items: center;
    gap: 10px;
    grid-column: 2;
    grid-row: 2;
    margin-block-start: var(--mp-space-2);
    --playback-progress-height: 4px;
    --playback-progress-track: var(--mp-deck-track);
    --playback-progress-fill-color: #fff;
}

.player-bar {
    flex: 1;
}

.player-bar.paused {
    --playback-progress-fill-color: rgba(255, 255, 255, 0.55);
}

.player-time {
    min-inline-size: 2.6em;
    font-variant-numeric: tabular-nums;
    font-size: 12px;
    color: var(--mp-deck-muted);
}

.player-time.end {
    text-align: end;
}

.player-bottom {
    grid-column: 2;
    grid-row: 3;
    min-inline-size: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-block-start: 10px;
}

.player-by {
    flex: 1;
    min-inline-size: 0;
    font-size: 13px;
    color: var(--mp-stage-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.mp-yours-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 2px 10px 2px 8px;
    border-radius: var(--mp-radius-pill);
    background: color-mix(in oklab, var(--mp-primary, var(--tblr-primary)) 16%, transparent);
    border: 1px solid color-mix(in oklab, var(--mp-primary, var(--tblr-primary)) 40%, transparent);
    color: var(--mp-text-primary);
    font-size: 13px;
    font-weight: 600;
    line-height: 1.45;
    animation: mp-yours-in 700ms var(--mp-ease, cubic-bezier(0.16, 1, 0.3, 1)) 200ms both;
}

.mp-yours-pill .ti {
    font-size: 15px;
}

@keyframes mp-yours-in {
    from {
        opacity: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .mp-yours-pill {
        animation: none;
    }
}

.player-listen {
    flex: none;
    align-items: center;
    gap: 6px;
    block-size: 36px;
    padding-inline: 12px 14px;
    border-radius: var(--mp-radius-pill);
    background: rgba(255, 255, 255, 0.1);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background-color 0.15s ease-out;
}

.player-listen:hover {
    background: var(--mp-deck-raised);
    color: #fff;
}

.player-listen:focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 2px;
}

.player-listen .ti {
    font-size: 16px;
}

.player-by b {
    color: #fff;
    font-weight: 600;
}

@media (max-width: 575px) {
    .player-main {
        column-gap: var(--mp-space-3);
        padding: 14px 14px var(--mp-space-3);
    }

    .player-art {
        grid-row: 1;
    }

    .player-progress,
    .player-bottom {
        grid-column: 1 / -1;
    }

    .player-progress {
        margin-block-start: var(--mp-space-3);
    }

    .player-title {
        font-size: 18px;
        min-block-size: 2.4em;
    }

    .player-artists {
        font-size: 14px;
    }

    .player-album {
        font-size: 12px;
    }
}
</style>
