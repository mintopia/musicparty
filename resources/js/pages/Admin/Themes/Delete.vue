<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {adminThemesCrumbs} from '@/lib/breadcrumbs';
import {Head, useForm} from '@inertiajs/vue3';
import {computed} from 'vue';
import {themeThumbStyle} from '@/lib/themeThumb';
import DeleteConfirmCard from '@/components/DeleteConfirmCard.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    editableTheme: {id: number; name: string; active: boolean; dark_mode: boolean; tokens: Record<string, string>};
}>();

const form = useForm({});

const thumbStyle = computed(() => themeThumbStyle(props.editableTheme));

function submit(): void {
    form.delete(`/admin/themes/${props.editableTheme.id}`);
}
</script>

<template>
    <AppLayout :title="`Delete ${editableTheme.name}`">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...adminThemesCrumbs(), {label: `Delete ${editableTheme.name}`}]" />
        </template>
        <Head :title="`Delete ${editableTheme.name}`" />
        <div class="mp-page-head">
            <div>
                <h1>Delete {{ editableTheme.name }}</h1>
                <p>This cannot be undone.</p>
            </div>
        </div>

        <DeleteConfirmCard
            class="mx-auto"
            style="max-inline-size: 560px"
            cancel-href="/admin/themes"
            :confirm-label="`Delete ${editableTheme.name}`"
            :disabled="form.processing"
            @submit="submit"
        >
            <p>
                Delete the theme <strong>{{ editableTheme.name }}</strong
                >?
            </p>
            <div class="d-inline-flex mb-3">
                <span class="mp-thumb" :style="thumbStyle" aria-hidden="true"><i></i><b></b></span>
            </div>
            <p v-if="editableTheme.active" class="text-secondary" data-test="delete-active-note">
                It is the active theme. The site goes back to the Default theme straight away, for everyone.
            </p>
        </DeleteConfirmCard>
    </AppLayout>
</template>
