<script setup lang="ts">
import DetailHeader from '@/components/Search/DetailHeader.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {partyCrumbs} from '@/lib/breadcrumbs';
import Toast from '@/components/Toast.vue';
import {Head} from '@inertiajs/vue3';
import {computed} from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import PartyPlayer from '@/components/PartyPlayer.vue';
import TrackList from '@/components/TrackList.vue';
import {useQueueSync} from '@/composables/useQueueSync';
import {useTrackVoting} from '@/composables/useTrackVoting';
import AppLayout from '@/layouts/AppLayout.vue';
import {search} from '@/routes/parties';
import {show as showAlbum} from '@/routes/parties/albums';
import type {LegacyPartyState, Paginator, TrackAnnotation} from '@/types';

const props = defineProps<{
    party: {code: string; name: string; downvotes: boolean; canManage: boolean};
    query: string | null;
    artist: {id: string; name: string; image_url: string | null} | null;
    tracks: Paginator<TrackAnnotation> | null;
    albums: Paginator<{id: string; name: string; image_url: string | null}> | null;
    retry: boolean;
    playerState: LegacyPartyState;
}>();

useQueueSync(props.party.code, ['tracks'], () => props.tracks?.data ?? []);
const {message, notice, requestTrack, vote, withdraw} = useTrackVoting(() => props.party.code, 'tracks');

const searchUrl = computed(() => {
    const url = search(props.party.code).url;

    return props.query ? `${url}?query=${encodeURIComponent(props.query)}` : url;
});
const queryString = computed(() => (props.query ? `?query=${encodeURIComponent(props.query)}` : ''));
const title = computed(() => `${props.artist?.name ?? 'Artist'} - ${props.party.name}`);
</script>

<template>
    <AppLayout :title="title">
        <template #breadcrumbs>
            <Breadcrumbs
                :items="[...partyCrumbs(party), {label: 'Search', href: searchUrl}, {label: artist?.name ?? 'Artist'}]"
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
                data-test="artist-retry"
            >
                <a :href="searchUrl" class="btn btn-primary">Back to search</a>
            </EmptyState>
            <EmptyState
                v-else-if="artist === null"
                icon="ti-user-off"
                title="Artist not found"
                description="This artist doesn't exist or isn't available from this party's music provider."
                data-test="artist-not-found"
            >
                <a :href="searchUrl" class="btn btn-primary">Back to search</a>
            </EmptyState>
            <template v-else>
                <DetailHeader
                    :title="artist.name"
                    :image-url="artist.image_url"
                    round
                    image-test="artist-image"
                    title-test="artist-name"
                >
                    <div class="text-secondary">Artist</div>
                </DetailHeader>
                <h2 class="h3">Top tracks</h2>
                <div v-if="tracks" class="card mb-4">
                    <TrackList
                        :tracks="tracks"
                        :can-downvote="party.downvotes"
                        empty-title="No top tracks for this artist"
                        :album-route="(id: string) => showAlbum({party: party.code, album: id}).url + queryString"
                        @request="requestTrack"
                        @vote="vote"
                        @withdraw="withdraw"
                    />
                </div>
                <h2 class="h3">Albums and singles</h2>
                <EmptyState v-if="albums && albums.data.length === 0" icon="ti-disc-off" title="No albums or singles" />
                <template v-else-if="albums">
                    <div class="row row-cards" data-test="artist-albums">
                        <div v-for="album in albums.data" :key="album.id" class="col-6 col-md-4 col-lg-3">
                            <a
                                :href="showAlbum({party: party.code, album: album.id}).url + queryString"
                                class="card card-link"
                            >
                                <img
                                    v-if="album.image_url"
                                    :src="album.image_url"
                                    :alt="album.name"
                                    class="card-img-top"
                                    loading="lazy"
                                    decoding="async"
                                />
                                <div class="card-body">{{ album.name }}</div>
                            </a>
                        </div>
                    </div>
                    <div class="mt-3 d-flex justify-content-center">
                        <Pagination :paginator="albums" />
                    </div>
                </template>
            </template>
        </div>
        <Toast
            :message="message ?? notice"
            :variant="message ? 'danger' : 'dark'"
            data-test="message"
            @dismiss="message = notice = null"
        />
    </AppLayout>
</template>
