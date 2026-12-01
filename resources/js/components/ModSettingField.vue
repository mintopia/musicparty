<script setup lang="ts">
import {computed} from 'vue';
import UserAutocompleteField from '@/components/UserAutocompleteField.vue';
import type {ModSetting} from '@/types';

const props = defineProps<{
    setting: ModSetting;
    modelValue: string | number | boolean | null;
    error?: string;
    id: string;
    userSearchUrl?: string;
    row?: boolean;
}>();

const emit = defineEmits<{'update:modelValue': [value: string | number | boolean | null]}>();

const inputType = computed(() => {
    switch (props.setting.type) {
        case 'secret':
            return 'password';
        case 'time_of_day':
            return 'time';
        case 'datetime':
            return 'datetime-local';
        case 'integer':
        case 'float':
            return 'number';
        default:
            return 'text';
    }
});

const isEndpoint = computed(() => /(^|_)(endpoint|url)$/.test(props.setting.code) && props.setting.type === 'string');

const widthClass = computed(() => {
    if (isEndpoint.value) {
        return 'mod-field-full';
    }
    switch (props.setting.type) {
        case 'integer':
        case 'float':
        case 'time_of_day':
            return 'mod-field-narrow';
        case 'datetime':
            return 'mod-field-medium';
        default:
            return 'mod-field-wide';
    }
});

const wrapperClass = computed(() => {
    if (!props.row) {
        return 'mb-3';
    }
    return props.setting.type === 'choice' || props.setting.type === 'text' || isEndpoint.value
        ? 'mod-setting-stack'
        : 'mod-setting-row';
});

function onInput(event: Event): void {
    const raw = (event.target as HTMLInputElement | HTMLTextAreaElement).value;
    if (props.setting.type === 'integer' || props.setting.type === 'float') {
        emit('update:modelValue', raw === '' ? null : Number(raw));
        return;
    }
    emit('update:modelValue', raw);
}
</script>

<template>
    <div :class="wrapperClass" data-test="mod-setting" :data-setting="setting.code">
        <div v-if="setting.type === 'boolean'" class="form-check form-switch" :class="{'mod-switch-row': row}">
            <input
                :id="id"
                type="checkbox"
                class="form-check-input"
                :class="{'is-invalid': error}"
                :checked="modelValue === true"
                data-test="setting-input"
                @change="emit('update:modelValue', ($event.target as HTMLInputElement).checked)"
            />
            <label :for="id" class="form-check-label">{{ setting.name }}</label>
        </div>
        <template v-else-if="setting.type === 'choice'">
            <div class="form-label">{{ setting.name }}<span v-if="setting.required" class="text-danger"> *</span></div>
            <div v-for="[key, label] in Object.entries(setting.options ?? {})" :key="key" class="form-check">
                <input
                    :id="`${id}-${key}`"
                    type="radio"
                    class="form-check-input"
                    :class="{'is-invalid': error}"
                    :name="id"
                    :value="key"
                    :checked="modelValue === key"
                    data-test="setting-input"
                    @change="emit('update:modelValue', key)"
                />
                <label :for="`${id}-${key}`" class="form-check-label">{{ label }}</label>
            </div>
        </template>
        <template v-else-if="setting.type === 'user'">
            <label :for="id" class="form-label">
                {{ setting.name }}<span v-if="setting.required" class="text-danger"> *</span>
            </label>
            <div class="mod-field-wide">
                <UserAutocompleteField
                    :id="id"
                    :model-value="typeof modelValue === 'number' ? modelValue : null"
                    :search-url="userSearchUrl ?? ''"
                    :initial-label="setting.value_label"
                    :initial-avatar="setting.value_avatar"
                    :invalid="!!error"
                    :required="setting.required"
                    @update:model-value="emit('update:modelValue', $event)"
                />
            </div>
        </template>
        <template v-else-if="setting.type === 'text'">
            <label :for="id" class="form-label">
                {{ setting.name }}<span v-if="setting.required" class="text-danger"> *</span>
            </label>
            <textarea
                :id="id"
                rows="5"
                class="form-control mod-field-wide mod-field-textarea"
                :class="{'is-invalid': error}"
                :value="String(modelValue ?? '')"
                data-test="setting-input"
                @input="onInput"
            ></textarea>
        </template>
        <template v-else>
            <label :for="id" class="form-label">
                {{ setting.name }}<span v-if="setting.required" class="text-danger"> *</span>
            </label>
            <input
                :id="id"
                :type="inputType"
                class="form-control"
                :class="[widthClass, {'is-invalid': error}]"
                :value="modelValue ?? ''"
                :step="setting.type === 'float' ? 'any' : setting.type === 'integer' ? '1' : undefined"
                :autocomplete="setting.type === 'secret' ? 'new-password' : undefined"
                :placeholder="setting.type === 'track' ? 'Track ID' : undefined"
                data-test="setting-input"
                @input="onInput"
            />
            <div v-if="setting.type === 'secret'" class="form-hint" data-test="secret-hint">
                {{ setting.has_value ? 'Currently set. Leave blank to keep it.' : 'Not set.' }}
            </div>
        </template>
        <div v-if="setting.description" class="form-hint">{{ setting.description }}</div>
        <div v-if="error" class="invalid-feedback d-block" data-test="setting-error">{{ error }}</div>
    </div>
</template>

<style scoped>
.mod-setting-stack {
    padding: 0.625rem 0;
    border-bottom: 1px solid var(--tblr-border-color);
}

.mod-setting-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 16rem);
    align-items: center;
    gap: var(--mp-space-1) var(--mp-space-5);
    padding: 0.625rem 0;
    border-bottom: 1px solid var(--tblr-border-color);
}

.mod-setting-row > label,
.mod-setting-row > .form-label {
    margin: 0;
}

.mod-setting-row > .form-hint,
.mod-setting-row > .invalid-feedback,
.mod-setting-row > .mod-switch-row {
    grid-column: 1 / -1;
}

.mod-setting-row > .form-hint {
    margin: 0;
}

.mod-setting-row .mod-field-narrow,
.mod-setting-row .mod-field-medium,
.mod-setting-row .mod-field-wide {
    max-width: none;
}

.mod-switch-row {
    display: flex;
    flex-direction: row-reverse;
    justify-content: space-between;
    align-items: center;
    padding-left: 0;
    margin: 0;
}

.mod-switch-row .form-check-input {
    float: none;
    margin: 0;
}

@media (max-width: 575.98px) {
    .mod-setting-row {
        grid-template-columns: minmax(0, 1fr);
    }
}

.mod-field-narrow {
    max-width: 10rem;
}

.mod-field-medium {
    max-width: 16rem;
}

.mod-field-wide {
    max-width: 28rem;
}

.mod-field-full {
    width: 100%;
    max-width: none;
}

.mod-field-textarea {
    resize: vertical;
}
</style>
