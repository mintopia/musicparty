<script setup lang="ts">
import {Head, useForm} from '@inertiajs/vue3';
import {computed, ref} from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import BrandingSettingsPanel from '@/components/AdminSettings/BrandingSettingsPanel.vue';
import GeneralSettingsPanel from '@/components/AdminSettings/GeneralSettingsPanel.vue';
import SocialProvidersPanel from '@/components/AdminSettings/SocialProvidersPanel.vue';
import SettingsTabs from '@/components/AdminSettings/SettingsTabs.vue';
import PageHead from '@/components/PageHead.vue';
import SaveBar from '@/components/SaveBar.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {adminCrumbs} from '@/lib/breadcrumbs';
import {SETTINGS_TABS, type SettingField, type SettingsTabId, type SocialProviderRow} from '@/lib/adminSettings';

const props = defineProps<{
    settings: SettingField[];
    socialProviders: SocialProviderRow[];
}>();

const form = useForm<Record<string, string | boolean | number>>(
    Object.fromEntries(props.settings.map((setting) => [setting.code, setting.value])),
);

const changedCount = computed(() => props.settings.filter((setting) => form[setting.code] !== setting.value).length);

const tab = ref<SettingsTabId>(initialTab());
const formTabs: SettingsTabId[] = ['general', 'branding'];

function initialTab(): SettingsTabId {
    const requested = new URLSearchParams(window.location.search).get('tab');
    return SETTINGS_TABS.find((t) => t.id === requested)?.id ?? 'general';
}

function discard(): void {
    for (const setting of props.settings) {
        form[setting.code] = setting.value;
    }
}

function submit(): void {
    form.patch('/admin/settings');
}
</script>

<template>
    <AppLayout title="Settings">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...adminCrumbs(), {label: 'Settings'}]" />
        </template>
        <Head title="Settings" />
        <div class="mp-narrow mp-touch">
            <PageHead title="Settings" summary="Site-wide settings for this Music Party instance." />

            <SettingsTabs :current="tab" local @select="tab = $event" />

            <form v-show="formTabs.includes(tab)" data-test="settings-form" @submit.prevent="submit">
                <div class="card">
                    <GeneralSettingsPanel v-show="tab === 'general'" :form="form" :settings="settings" />
                    <BrandingSettingsPanel v-show="tab === 'branding'" :form="form" :settings="settings" />
                </div>

                <SaveBar
                    v-if="changedCount > 0"
                    :summary="`${changedCount} unsaved ${changedCount === 1 ? 'change' : 'changes'}`"
                    :saving="form.processing"
                    @discard="discard"
                />
            </form>

            <SocialProvidersPanel v-show="tab === 'providers'" :social-providers="socialProviders" />
        </div>
    </AppLayout>
</template>
