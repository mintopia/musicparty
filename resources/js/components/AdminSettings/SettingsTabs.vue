<script setup lang="ts">
import {Link} from '@inertiajs/vue3';
import {SETTINGS_TABS, type SettingsTabId} from '@/lib/adminSettings';
import {index as adminThemes} from '@/routes/admin/themes';

const props = defineProps<{current: SettingsTabId | 'themes'; local?: boolean}>();
const emit = defineEmits<{select: [id: SettingsTabId]}>();

function onKeydown(event: KeyboardEvent): void {
    const index = SETTINGS_TABS.findIndex((t) => t.id === props.current);
    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
    if (step === 0 || index < 0) {
        return;
    }
    const next = SETTINGS_TABS[(index + step + SETTINGS_TABS.length) % SETTINGS_TABS.length];
    emit('select', next.id);
    document.getElementById(`tab-${next.id}`)?.focus();
}
</script>

<template>
    <div v-if="local" class="underline-tabs mb-4" role="tablist" aria-label="Settings sections" @keydown="onKeydown">
        <button
            v-for="t in SETTINGS_TABS"
            :id="`tab-${t.id}`"
            :key="t.id"
            type="button"
            role="tab"
            class="underline-tab"
            :class="{active: current === t.id}"
            :aria-selected="current === t.id"
            :aria-controls="`panel-${t.id}`"
            :tabindex="current === t.id ? 0 : -1"
            :data-test="`tab-${t.id}`"
            @click="emit('select', t.id)"
        >
            {{ t.label }}
        </button>
        <Link :href="adminThemes().url" class="underline-tab" data-test="themes-link">Themes</Link>
    </div>
    <nav v-else class="underline-tabs mb-4" aria-label="Settings sections">
        <Link
            v-for="t in SETTINGS_TABS"
            :key="t.id"
            :href="`/admin/settings?tab=${t.id}`"
            class="underline-tab"
            :data-test="`tab-${t.id}`"
        >
            {{ t.label }}
        </Link>
        <Link :href="adminThemes().url" class="underline-tab active" aria-current="page" data-test="themes-link">
            Themes
        </Link>
    </nav>
</template>
