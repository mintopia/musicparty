<script setup lang="ts">
import type {LinkTarget, Paginator, TrackAnnotation} from '@/types';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import TrackRow from '@/components/TrackRow.vue';

const props = withDefaults(
    defineProps<{
        tracks: Paginator<TrackAnnotation>;
        canDownvote?: boolean;
        emptyTitle?: string;
        albumRoute?: (id: string) => LinkTarget;
        artistRoute?: (id: string) => LinkTarget;
        numbered?: boolean;
    }>(),
    {canDownvote: false, emptyTitle: 'No tracks found', numbered: false},
);

const positionOf = (index: number): number =>
    (props.tracks.current_page - 1) * (props.tracks.per_page ?? props.tracks.data.length) + index + 1;

const emit = defineEmits<{
    request: [track: TrackAnnotation];
    vote: [track: TrackAnnotation, value: -1 | 0 | 1];
    withdraw: [track: TrackAnnotation];
}>();
</script>

<template>
    <EmptyState v-if="tracks.data.length === 0" icon="ti-music-off" :title="emptyTitle" />
    <div v-else>
        <div class="list-group list-group-flush">
            <TrackRow
                v-for="(track, index) in tracks.data"
                :key="`${track.provider_id}:${track.id}`"
                :track="track"
                :track-number="numbered ? positionOf(index) : undefined"
                :can-downvote="canDownvote"
                :album-route="albumRoute"
                :artist-route="artistRoute"
                @request="emit('request', $event)"
                @vote="(t, v) => emit('vote', t, v)"
                @withdraw="emit('withdraw', $event)"
            />
        </div>
        <div v-if="tracks.last_page > 1" class="py-3 d-flex justify-content-center" data-test="track-pagination">
            <Pagination :paginator="tracks" />
        </div>
    </div>
</template>
