<script setup lang="ts">
import {computed} from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {adminCrumbs} from '@/lib/breadcrumbs';
import {Head} from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import PageHead from '@/components/PageHead.vue';
import ModPanel from '@/components/ModPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {adminModUrl, adminModUsersUrl, groupMods} from '@/lib/mods';
import type {AdminMod} from '@/types';

const props = defineProps<{mods: AdminMod[]}>();

const groups = computed(() => groupMods(props.mods));
</script>

<template>
    <AppLayout title="Mod settings">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...adminCrumbs(), {label: 'Mods'}]" />
        </template>
        <Head title="Mod settings" />
        <div class="col-xl-8 offset-xl-2 col-lg-10 offset-lg-1">
            <PageHead title="Mods" summary="Installed on this instance. Turn a mod on here to let parties use it." />
            <div v-if="mods.length === 0" class="card">
                <EmptyState
                    icon="ti-puzzle-off"
                    title="No mods installed"
                    description="Mods add features such as AI Request Review. Nothing is installed on this instance, so parties see no Mods tab."
                />
            </div>
            <div v-else>
                <section v-for="group in groups" :key="group.name" class="mod-group" :data-group="group.name">
                    <h2 class="mod-group-heading">
                        {{ group.name }} <span class="mod-group-count">{{ group.mods.length }}</span>
                    </h2>
                    <ModPanel
                        v-for="mod in group.mods"
                        :key="mod.code"
                        :mod="mod"
                        :url="adminModUrl(mod.code)"
                        :user-search-url="adminModUsersUrl()"
                    />
                </section>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.mod-group + .mod-group {
    margin-top: var(--mp-space-6);
}

.mod-group-heading {
    display: flex;
    align-items: center;
    gap: var(--mp-space-2);
    margin: 0 0 var(--mp-space-3);
    font-size: var(--mp-fs-h3);
    font-weight: 650;
}

.mod-group-count {
    padding: 0 var(--mp-space-2);
    border-radius: var(--mp-radius-pill);
    background: var(--tblr-bg-surface-secondary);
    color: var(--tblr-secondary);
    font-size: 0.75rem;
    font-weight: 600;
}
</style>
