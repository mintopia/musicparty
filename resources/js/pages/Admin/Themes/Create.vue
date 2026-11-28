<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {adminThemesCrumbs} from '@/lib/breadcrumbs';
import {Head, Link, useForm} from '@inertiajs/vue3';
import ThemeForm from '@/components/ThemeForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    editableTheme: {name: string; css: string; tokens: Record<string, string>; active: boolean; dark_mode: boolean};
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
    form.post('/admin/themes');
}
</script>

<template>
    <AppLayout title="Add theme">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...adminThemesCrumbs(), {label: 'Add theme'}]" />
        </template>
        <Head title="Add theme" />
        <form @submit.prevent="submit">
            <div class="mp-page-head">
                <div>
                    <h1>Add theme</h1>
                    <p>Start from the defaults and change only what you need.</p>
                </div>
                <div class="btn-list mp-btn-row">
                    <Link href="/admin/themes" class="btn btn-link">Cancel</Link>
                    <button type="submit" class="btn btn-primary" :disabled="form.processing">Create theme</button>
                </div>
            </div>
            <ThemeForm :form="form" :readonly="false" :colour-tokens="colourTokens" />
        </form>
    </AppLayout>
</template>
