<script setup lang="ts">
import SearchTileRow from '@/components/Search/SearchTileRow.vue';
import SearchSectionHead from '@/components/Search/SearchSectionHead.vue';
import TrackRowPlaceholder from '@/components/TrackRowPlaceholder.vue';
</script>

<template>
    <div class="placeholder-wave" aria-busy="true" aria-label="Loading results" data-test="results-loading">
        <div class="row g-4 mt-0">
            <div class="col-md-5 col-xxl-4 d-flex flex-column">
                <SearchSectionHead title="Top result" />
                <div class="card top-result flex-fill" data-test="top-placeholder">
                    <div class="card-body top-body">
                        <span class="placeholder rounded top-cover-placeholder"></span>
                        <div>
                            <div><span class="placeholder col-8 top-title-placeholder"></span></div>
                            <div class="mt-2"><span class="placeholder placeholder-sm col-5"></span></div>
                        </div>
                        <div><span class="placeholder btn btn-primary disabled action-placeholder"></span></div>
                    </div>
                </div>
            </div>
            <div class="col-md-7 col-xxl-8">
                <SearchSectionHead title="Tracks" />
                <div class="card">
                    <div class="list-group list-group-flush">
                        <TrackRowPlaceholder v-for="n in 4" :key="n" compact />
                    </div>
                </div>
            </div>
        </div>
        <SearchSectionHead title="Albums" />
        <SearchTileRow data-test="album-placeholders">
            <div v-for="n in 10" :key="n" class="tile-placeholder album-tile-placeholder">
                <span class="placeholder rounded d-block w-100 tile-art"></span>
                <div class="mt-2"><span class="placeholder col-10"></span></div>
                <div class="mt-1"><span class="placeholder placeholder-sm col-6"></span></div>
            </div>
        </SearchTileRow>
        <SearchSectionHead title="Artists" />
        <SearchTileRow round data-test="artist-placeholders">
            <div v-for="n in 10" :key="n" class="tile-placeholder artist-tile-placeholder">
                <span class="placeholder rounded-circle d-block w-100 tile-art"></span>
                <div class="mt-2"><span class="placeholder col-10"></span></div>
                <div class="mt-1"><span class="placeholder placeholder-sm col-6"></span></div>
            </div>
        </SearchTileRow>
    </div>
</template>

<style scoped>
.top-result {
    container-type: inline-size;
}

.top-body {
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: var(--mp-space-4);
    text-align: center;
}

.top-cover-placeholder {
    display: block;
    width: 88px;
    height: 88px;
}

@container (min-width: 20rem) {
    .top-body {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-content: center;
        align-items: center;
        justify-items: start;
        gap: var(--mp-space-3) var(--mp-space-5);
        text-align: start;
    }

    .top-body > .top-cover-placeholder {
        grid-row: span 2;
        width: 112px;
        height: 112px;
    }
}

@container (min-width: 28rem) {
    .top-body > .top-cover-placeholder {
        width: 136px;
        height: 136px;
    }
}

.top-title-placeholder {
    height: 26px;
}

.action-placeholder {
    width: 112px;
    height: 36px;
}

.tile-art {
    aspect-ratio: 1;
}

@media (prefers-reduced-motion: reduce) {
    .placeholder-wave .placeholder {
        animation: none;
    }
}
</style>
