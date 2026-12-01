<script setup lang="ts">
import {useForm} from '@inertiajs/vue3';
import {computed, ref} from 'vue';
import ModCard from '@/components/ModCard.vue';
import ModSettingField from '@/components/ModSettingField.vue';
import {
    AI_REVIEW_MOD,
    aiReviewActivityStats,
    aiReviewStats,
    buildSettings,
    initialSettingValue,
    modIcon,
    visibleAiReviewSettings,
} from '@/lib/mods';
import type {ModSettingValue} from '@/lib/mods';
import type {AdminMod} from '@/types';

const props = defineProps<{
    mod: AdminMod;
    url: string;
    userSearchUrl: string;
}>();

const open = ref(false);
const stats = computed(() =>
    props.mod.code === AI_REVIEW_MOD
        ? [
              ...(props.mod.settings.length ? aiReviewStats(props.mod.settings, form.settings) : []),
              ...aiReviewActivityStats(props.mod.review_stats),
          ]
        : undefined,
);

const visibleSettings = computed(() =>
    props.mod.code === AI_REVIEW_MOD ? visibleAiReviewSettings(props.mod.settings, form.settings) : props.mod.settings,
);

const form = useForm({
    settings: Object.fromEntries(props.mod.settings.map((s) => [s.code, initialSettingValue(s)])) as Record<
        string,
        ModSettingValue
    >,
});

function errorFor(settingCode: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[`mods.${props.mod.code}.settings.${settingCode}`];
}

function submit(): void {
    form.transform((data) => ({
        settings: buildSettings(props.mod.settings, data.settings),
    })).put(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            for (const s of props.mod.settings) {
                if (s.type === 'secret') {
                    form.settings[s.code] = '';
                }
            }
        },
    });
}
</script>

<template>
    <ModCard
        :id="`mod-${mod.code}`"
        v-model:open="open"
        :name="mod.name"
        :description="mod.description"
        :icon="modIcon(mod.code)"
        :stats="stats"
        :data-mod="mod.code"
    >
        <p v-if="mod.settings.length === 0" class="mod-panel-form text-secondary mb-0" data-test="mod-no-settings">
            This mod is configured per party, in each party's Mods settings.
        </p>
        <form v-else class="mod-panel-form" data-test="mod-form" @submit.prevent="submit">
            <ModSettingField
                v-for="setting in visibleSettings"
                :id="`mod-${mod.code}-${setting.code}`"
                :key="setting.code"
                v-model="form.settings[setting.code]"
                row
                :setting="setting"
                :error="errorFor(setting.code)"
                :user-search-url="userSearchUrl"
            />
            <div class="mod-panel-actions">
                <button type="submit" class="btn btn-primary" :disabled="form.processing" data-test="save">Save</button>
            </div>
        </form>
    </ModCard>
</template>

<style scoped>
.mod-panel-form {
    padding: var(--mp-space-1) 1.25rem var(--mp-space-4);
}

.mod-panel-actions {
    display: flex;
    justify-content: flex-end;
    padding-top: var(--mp-space-3);
}

@media (max-width: 767.98px) {
    .mod-panel-actions .btn {
        min-block-size: 44px;
    }
}
</style>
