<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {adminThemesCrumbs} from '@/lib/breadcrumbs';
import {Head, Link, useForm} from '@inertiajs/vue3';
import ThemeForm from '@/components/ThemeForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    editableTheme: {
        id: number;
        name: string;
        css: string;
        tokens: Record<string, string>;
        active: boolean;
        dark_mode: boolean;
        readonly: boolean;
        updated_at: string | null;
    };
    colourTokens: {token: string; label: string; default: string}[];
}>();

const form = useForm({
    name: props.editableTheme.name,
    css: props.editableTheme.css,
    active: props.editableTheme.active,
    dark_mode: props.editableTheme.dark_mode,
    tokens: {...props.editableTheme.tokens},
});

function submit(): void {
    form.patch(`/admin/themes/${props.editableTheme.id}`);
}
</script>

<template>
    <AppLayout :title="`Edit ${editableTheme.name}`">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...adminThemesCrumbs(), {label: `Edit ${editableTheme.name}`}]" />
        </template>
        <Head :title="`Edit ${editableTheme.name}`" />
        <form @submit.prevent="submit">
            <div class="mp-page-head">
                <div>
                    <h1>Edit {{ editableTheme.name }}</h1>
                    <p>{{ editableTheme.active ? `Active since ${editableTheme.updated_at}.` : 'Not in use.' }}</p>
                </div>
                <div class="btn-list mp-btn-row">
                    <Link href="/admin/themes" class="btn btn-link">Cancel</Link>
                    <button type="submit" class="btn btn-primary" :disabled="form.processing">Save changes</button>
                </div>
            </div>
            <div v-if="editableTheme.readonly" class="alert alert-info alert-important mb-4">
                It is not possible to edit this theme, you can only set it to be active and change dark mode.
            </div>
            <ThemeForm :form="form" :readonly="editableTheme.readonly" :colour-tokens="colourTokens" />
        </form>
    </AppLayout>
</template>
