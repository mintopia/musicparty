<script setup lang="ts">
import {computed, ref, watch} from 'vue';
import PlaybackProgress from '@/components/PlaybackProgress.vue';
import {combineArtists} from '@/lib/artists';
import {isWhamageddon, whamageddonName} from '@/lib/decoration';
import type {LegacyTvPartyState} from '@/types';

const props = defineProps<{
    state: LegacyTvPartyState;
    hasLength: boolean;
    progressPercent: number;
    elapsedLabel: string;
    totalLabel: string;
}>();

const artUrl = computed(() => props.state.now?.album?.image_url ?? null);
const failedArt = ref<string | null>(null);
const showArt = computed(() => artUrl.value !== null && artUrl.value !== '' && failedArt.value !== artUrl.value);
const trackKey = computed(() => props.state.now?.provider_track_id ?? props.state.now?.name ?? '');
const changed = ref(false);
watch(trackKey, (next, previous) => {
    if (previous !== '' && next !== '') {
        changed.value = true;
    }
});
const wham = computed(() => isWhamageddon(props.state.now));
const isCurrentTrack = computed(
    () =>
        props.state.current !== null &&
        props.state.now !== null &&
        props.state.current.provider_track_id === props.state.now.provider_track_id,
);
</script>

<template>
    <section v-if="state.now !== null && wham" class="tv-wham" aria-label="Now playing" data-test="wham-takeover">
        <div class="wham-word" data-test="wham-word">{{ whamageddonName(state.now) }}</div>
        <div class="tv-wham-out">Everyone listening is out.</div>
        <div class="tv-wham-track">
            <img
                v-if="showArt"
                :src="artUrl ?? undefined"
                alt=""
                width="168"
                height="168"
                decoding="async"
                @error="failedArt = artUrl"
            />
            <div>
                <b :title="state.now.name" data-test="now-name">{{ state.now.name }}</b>
                <span>
                    {{ combineArtists(state.now.artists) }}
                    <template v-if="hasLength"> &middot; {{ elapsedLabel }} / {{ totalLabel }}</template>
                </span>
            </div>
        </div>
    </section>
    <section v-else-if="state.now !== null" class="tv-now" :class="{'is-changing': changed}" aria-label="Now playing">
        <div v-if="showArt" class="tv-art tv-art-stack">
            <Transition name="tv-art-fade">
                <img
                    :key="artUrl ?? ''"
                    class="tv-art-img"
                    :src="artUrl ?? undefined"
                    alt=""
                    width="460"
                    height="460"
                    decoding="async"
                    @error="failedArt = artUrl"
                />
            </Transition>
        </div>
        <div v-else class="tv-art tv-art-blank mp-art-blank" data-test="art-blank">
            <i class="ti ti-vinyl" aria-hidden="true"></i>
        </div>
        <div class="tv-now-body">
            <h2
                :key="`${trackKey}:name`"
                class="tv-track-name tv-rise"
                style="--rise-step: 0"
                :title="state.now.name"
                data-test="now-name"
            >
                {{ state.now.name }}
            </h2>
            <p :key="`${trackKey}:artists`" class="tv-artists tv-rise" style="--rise-step: 1">
                {{ combineArtists(state.now.artists) }}
            </p>
            <p v-if="state.now.album?.name" :key="`${trackKey}:album`" class="tv-album tv-rise" style="--rise-step: 1">
                {{ state.now.album.name }}
            </p>
            <div class="tv-spacer"></div>
            <div class="tv-by-row">
                <span
                    v-if="isCurrentTrack"
                    :key="`${trackKey}:by`"
                    class="tv-by tv-rise"
                    style="--rise-step: 2"
                    data-test="requested-by"
                >
                    <template v-if="state.current?.user != null">
                        Requested by <b>{{ state.current.user }}</b>
                    </template>
                    <template v-else>From fallback playlist</template>
                </span>
                <span v-else class="tv-by"></span>
                <span v-if="state.current" class="tv-score" data-test="tv-score">
                    <i class="ti ti-thumb-up" aria-hidden="true"></i>{{ state.current.rating ?? 0 }}
                </span>
            </div>
            <div v-if="hasLength" class="tv-progress-row" data-test="progress-row">
                <span class="tv-time">{{ elapsedLabel }}</span>
                <PlaybackProgress :key="trackKey" class="tv-progress" :percent="progressPercent" />
                <span class="tv-time end">{{ totalLabel }}</span>
            </div>
        </div>
    </section>
</template>

<style scoped>
.tv-wham {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-block-size: 0;
    text-align: center;
}

.tv-wham .wham-word {
    font-size: calc(58 * var(--u));
    white-space: nowrap;
}

.tv-wham-out {
    margin-block-start: calc(14 * var(--u));
    font-size: calc(26 * var(--u));
    font-weight: 650;
    color: #fff;
}

.tv-wham-track {
    display: flex;
    align-items: center;
    gap: calc(20 * var(--u));
    margin-block-start: calc(24 * var(--u));
    text-align: start;
}

.tv-wham-track img {
    inline-size: calc(84 * var(--u));
    block-size: calc(84 * var(--u));
    border-radius: calc(6 * var(--u));
    object-fit: cover;
    box-shadow:
        0 0 0 calc(2 * var(--u)) var(--mp-stage-strong),
        0 calc(8 * var(--u)) calc(24 * var(--u)) rgba(0, 0, 0, 0.35);
}

.tv-wham-track b {
    display: block;
    color: #fff;
    font-size: calc(30 * var(--u));
    font-weight: 650;
}

.tv-wham-track span {
    color: var(--mp-stage-strong);
    font-size: calc(20 * var(--u));
    font-variant-numeric: tabular-nums;
}

.tv-now {
    display: flex;
    align-items: stretch;
    gap: calc(32 * var(--u));
    margin-block-start: calc(22 * var(--u));
    padding-inline: calc(32 * var(--u));
}

.tv-art {
    flex: none;
    display: block;
    inline-size: calc(230 * var(--u));
    block-size: calc(230 * var(--u));
    border-radius: calc(8 * var(--u));
    box-shadow: 0 calc(14 * var(--u)) calc(40 * var(--u)) rgba(0, 0, 0, 0.5);
    object-fit: cover;
}

.tv-art-stack {
    position: relative;
}

.tv-art-img {
    position: absolute;
    inset: 0;
    inline-size: 100%;
    block-size: 100%;
    border-radius: inherit;
    object-fit: cover;
}

.tv-art-fade-enter-active,
.tv-art-fade-leave-active {
    transition: opacity 600ms ease-in-out;
}

.tv-art-fade-enter-from {
    opacity: 0;
}

.tv-art-fade-leave-to {
    opacity: 1;
}

.is-changing .tv-rise {
    animation: tv-rise 400ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    animation-delay: calc(150ms + var(--rise-step) * 60ms);
}

@keyframes tv-rise {
    from {
        opacity: 0;
        transform: translateY(calc(11 * var(--u)));
    }
}

@media (prefers-reduced-motion: reduce) {
    .tv-art-fade-enter-active,
    .tv-art-fade-leave-active {
        transition-duration: 150ms;
    }

    .is-changing .tv-rise {
        animation-name: tv-fade;
        animation-duration: 150ms;
        animation-delay: 0s;
    }

    @keyframes tv-fade {
        from {
            opacity: 0;
        }
    }
}

.tv-art-blank {
    font-size: calc(80 * var(--u));
}

.tv-now-body {
    flex: 1;
    min-inline-size: 0;
    display: flex;
    flex-direction: column;
}

.tv-track-name {
    margin: 0;
    color: #fff;
    font-size: calc(36 * var(--u));
    font-weight: 700;
    letter-spacing: -0.015em;
    line-height: 1.15;
    overflow-wrap: anywhere;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.tv-artists,
.tv-album {
    margin: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.tv-artists {
    margin-block-start: calc(10 * var(--u));
    font-size: calc(21 * var(--u));
    color: var(--mp-stage-strong);
}

.tv-album {
    margin-block-start: calc(4 * var(--u));
    font-size: calc(16 * var(--u));
    color: rgba(255, 255, 255, 0.62);
}

.tv-spacer {
    flex: 1;
}

.tv-by-row {
    display: flex;
    align-items: center;
    gap: calc(14 * var(--u));
}

.tv-by {
    flex: 1;
    min-inline-size: 0;
    font-size: calc(16 * var(--u));
    color: var(--mp-stage-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.tv-by b {
    color: #fff;
    font-weight: 600;
}

.tv-score {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: calc(8 * var(--u));
    font-size: calc(18 * var(--u));
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.tv-score .ti {
    font-size: calc(22 * var(--u));
}

.tv-progress-row {
    display: flex;
    align-items: center;
    gap: calc(14 * var(--u));
    margin-block-start: calc(14 * var(--u));
}

.tv-progress {
    flex: 1;
}

.tv-time {
    min-inline-size: 3em;
    font-size: calc(14 * var(--u));
    font-variant-numeric: tabular-nums;
    color: var(--mp-stage-muted);
}

.tv-time.end {
    text-align: end;
}
</style>
