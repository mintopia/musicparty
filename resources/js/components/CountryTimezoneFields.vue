<script setup lang="ts">
import {computed} from 'vue';
import OptionPicker from '@/components/OptionPicker.vue';
import SettingRow from '@/components/SettingRow.vue';
import {countryOptionsFor} from '@/lib/countries';
import {timezoneOffsetLabel} from '@/lib/timezones';

const props = defineProps<{
    instanceTimezone: string;
    timezones: string[];
    errors: Partial<Record<string, string>>;
}>();

const country = defineModel<string>('country', {required: true});
const timezone = defineModel<string>('timezone', {required: true});

const countryOptions = computed(() =>
    countryOptionsFor(country.value).map((option) => ({value: option.code, label: option.name, meta: option.code})),
);
const timezoneOptions = computed(() => [
    {value: '', label: `Use instance timezone (${props.instanceTimezone})`},
    ...props.timezones.map((identifier) => ({
        value: identifier,
        label: identifier,
        meta: timezoneOffsetLabel(identifier),
    })),
]);
</script>

<template>
    <SettingRow label="Country" for="country" hint="Used for search and browse results" :error="errors.country">
        <OptionPicker
            id="country"
            v-model="country"
            label="Country"
            :options="countryOptions"
            :invalid="Boolean(errors.country)"
        />
    </SettingRow>
    <SettingRow
        label="Timezone"
        for="timezone"
        hint="Used by time-based mods and scheduled requests. Blank uses the instance timezone"
        :error="errors.timezone"
    >
        <OptionPicker
            id="timezone"
            v-model="timezone"
            label="Timezone"
            :options="timezoneOptions"
            :invalid="Boolean(errors.timezone)"
        />
    </SettingRow>
</template>
