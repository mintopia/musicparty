<script setup lang="ts">
import {computed} from 'vue';
import {formatMs} from '@/lib/dashboard';
import {combineArtists} from '@/lib/artists';
import {isWhamageddon, whamageddonName} from '@/lib/decoration';
import type {LegacyTrack} from '@/types';

const props = defineProps<{next: LegacyTrack | null}>();

const nextArt = computed(() => props.next?.album?.image_url ?? null);
const wham = computed(() => isWhamageddon(props.next));
const nextArtists = computed(() => combineArtists(props.next?.artists));
</script>

<template>
    <div class="player-next" :class="{'wham-next': wham}" data-test="up-next">
        <template v-if="next">
            <span class="player-next-label">Up next</span>
            <img
                v-if="nextArt"
                class="player-next-art"
                data-handoff="next-art"
                :src="nextArt"
                alt=""
                width="32"
                height="32"
                loading="lazy"
                decoding="async"
            />
            <span
                v-else
                class="player-next-art player-next-blank mp-art-blank"
                data-handoff="next-art"
                aria-hidden="true"
            >
                <i class="ti ti-vinyl"></i>
            </span>
            <span class="player-next-meta" data-handoff="next-meta" :title="`${next.name} · ${nextArtists}`">
                <b>{{ next.name }}</b>
                <span v-if="wham" class="wham-tag" data-test="wham-tag"
                    >{{ whamageddonName(next) }}<span class="inc"> incoming</span></span
                >
                <span
                    v-if="next.decoration?.label"
                    class="player-next-tag"
                    :style="next.decoration.accent ? {backgroundColor: next.decoration.accent} : undefined"
                    data-test="decoration-label"
                    >{{ next.decoration.label }}</span
                >
                <span class="next-artists">{{ ` · ${nextArtists}` }}</span>
            </span>
            <span class="player-time end" data-handoff="next-time">{{ formatMs(next.length) }}</span>
        </template>
        <span v-else class="player-next-meta" data-test="nothing-queued"> Nothing queued, search to add a track </span>
    </div>
</template>

<style scoped>
.player-next {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 20px;
    border-block-start: 1px solid var(--mp-deck-border);
    font-size: 13px;
    color: var(--mp-stage-muted);
}

.player-next.wham-next {
    background: var(--wham-deep);
    border-block-start-color: rgba(255, 255, 255, 0.3);
    color: #fff;
}

.wham-next .player-next-label {
    color: rgba(255, 255, 255, 0.85);
}

.wham-next .wham-tag {
    margin-inline: var(--mp-space-2);
}

.player-next-label {
    flex: none;
    color: rgba(255, 255, 255, 0.6);
}

.player-next-art {
    flex: none;
    inline-size: 32px;
    block-size: 32px;
    border-radius: var(--mp-radius-sm);
    object-fit: cover;
}

.player-next-blank {
    font-size: 16px;
}

.player-next-meta {
    flex: 1;
    min-inline-size: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.player-next-meta b {
    color: #fff;
    font-weight: 550;
}

.player-next-tag {
    margin-inline: var(--mp-space-2);
    padding: 1px 7px;
    border-radius: var(--mp-radius-sm);
    background: rgba(255, 255, 255, 0.18);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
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

@media (max-width: 575px) {
    .player-next {
        padding-inline: 14px;
    }

    .wham-next .player-next-meta {
        display: flex;
        align-items: center;
    }

    .wham-next .player-next-meta b {
        min-inline-size: 0;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .wham-next .next-artists {
        display: none;
    }

    .wham-next .wham-tag {
        margin-inline: 6px 0;
    }

    .wham-next .wham-tag .inc {
        display: none;
    }
}
</style>
