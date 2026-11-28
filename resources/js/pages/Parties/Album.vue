<script setup lang="ts">
import DetailHeader from '@/components/Search/DetailHeader.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {partyCrumbs} from '@/lib/breadcrumbs';
import Toast from '@/components/Toast.vue';
import {Head, Link, router} from '@inertiajs/vue3';
import axios from 'axios';
import {computed, ref} from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PartyPlayer from '@/components/PartyPlayer.vue';
import TrackList from '@/components/TrackList.vue';
import {useQueueSync} from '@/composables/useQueueSync';
import {useRequestTrack} from '@/composables/useRequestTrack';
import AppLayout from '@/layouts/AppLayout.vue';
import {store as storeVote} from '@/routes/api/v1/parties/upcomingsongs/vote';
import {search} from '@/routes/parties';
import {show as showArtist} from '@/routes/parties/artists';
import type {LegacyPartyState, Paginator, TrackAnnotation} from '@/types';

const props = defineProps<{
    party: {code: string; name: string; downvotes: boolean; canManage: boolean};
    query: string | null;
    album: {
        id: string;
        name: string;
        image_url: string | null;
        artists: {id: string; name: string}[];
        release_year: string | null;
        track_count: number;
    } | null;
    tracks: Paginator<TrackAnnotation> | null;
    retry: boolean;
    playerState: LegacyPartyState;
}>();

useQueueSync(props.party.code, ['tracks'], () => props.tracks?.data ?? []);
const message = ref<string | null>(null);
const {status, reason, request} = useRequestTrack(() => props.party.code);

const searchUrl = computed(() => {
    const url = search(props.party.code).url;

    return props.query ? `${url}?query=${encodeURIComponent(props.query)}` : url;
});
const title = computed(() => `${props.album?.name ?? 'Album'} - ${props.party.name}`);

function showMessage(text: string): void {
    message.value = text;
    setTimeout(() => {
        message.value = null;
    }, 5000);
}

async function requestTrack(track: TrackAnnotation): Promise<void> {
    await request(track.id);
    if (status.value === 'success') {
        router.reload({only: ['tracks']});
    } else if (status.value === 'blocked' || status.value === 'error') {
        showMessage(reason.value ?? 'This track cannot be requested.');
    }
}

async function vote(track: TrackAnnotation, value: -1 | 0 | 1): Promise<void> {
    const route = storeVote({party: props.party.code, upcomingsong: track.queue.upcoming_id as number});
    try {
        const response = await axios.request({url: route.url, method: route.method, data: {vote: value}});
        const data = response.data.data as {score: number; vote: number | null; user: string | null};
        track.queue = {...track.queue, score: data.score, vote: data.vote, requested_by: data.user};
    } catch (error) {
        if (axios.isAxiosError(error) && error.response?.status === 400) {
            showMessage((error.response.data as {message: string}).message);
        }
    }
}
</script>

<template>
    <AppLayout :title="title">
        <template #breadcrumbs>
            <Breadcrumbs
                :items="[...partyCrumbs(party), {label: 'Search', href: searchUrl}, {label: album?.name ?? 'Album'}]"
            />
        </template>
        <template #header>
            <PartyPlayer :code="party.code" :initial-state="playerState" />
        </template>
        <Head :title="title" />
        <div class="mp-search-touch col-xl-8 offset-xl-2 col-lg-10 offset-lg-1">
            <EmptyState
                v-if="retry"
                icon="ti-plug-connected-x"
                title="Try again shortly"
                description="The music provider is busy right now."
                data-test="album-retry"
            >
                <a :href="searchUrl" class="btn btn-primary">Back to search</a>
            </EmptyState>
            <EmptyState
                v-else-if="album === null"
                icon="ti-disc-off"
                title="Album not found"
                description="This album doesn't exist or isn't available from this party's music provider."
                data-test="album-not-found"
            >
                <a :href="searchUrl" class="btn btn-primary">Back to search</a>
            </EmptyState>
            <template v-else>
                <DetailHeader
                    :title="album.name"
                    :image-url="album.image_url"
                    image-test="album-art"
                    title-test="album-name"
                >
                    <div class="fs-3" data-test="album-artists">
                        <template v-for="(artist, index) in album.artists" :key="artist.id">
                            <template v-if="index > 0">, </template>
                            <Link
                                :href="
                                    showArtist({party: party.code, artist: artist.id}).url +
                                    (query ? `?query=${encodeURIComponent(query)}` : '')
                                "
                                >{{ artist.name }}</Link
                            >
                        </template>
                    </div>
                    <div class="text-secondary" data-test="album-meta">
                        <template v-if="album.release_year">{{ album.release_year }} · </template>
                        {{ album.track_count }} {{ album.track_count === 1 ? 'track' : 'tracks' }}
                    </div>
                </DetailHeader>
                <div v-if="tracks" class="card">
                    <TrackList
                        :tracks="tracks"
                        :can-downvote="party.downvotes"
                        numbered
                        empty-title="No tracks on this album"
                        :artist-route="
                            (id: string) =>
                                showArtist({party: party.code, artist: id}).url +
                                (query ? `?query=${encodeURIComponent(query)}` : '')
                        "
                        @request="requestTrack"
                        @vote="vote"
                    />
                </div>
            </template>
        </div>
        <Toast v-if="message" :message="message" variant="danger" data-test="message" @dismiss="message = null" />
    </AppLayout>
</template>
