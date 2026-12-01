<script setup lang="ts">
import {nextTick, ref, useId, watch} from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: boolean;
        title: string;
        message?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        icon?: string;
        busy?: boolean;
        testPrefix?: string;
    }>(),
    {confirmLabel: 'Confirm', cancelLabel: 'Cancel'},
);

const titleId = useId();
const cancelButton = ref<HTMLButtonElement | null>(null);

watch(
    () => props.modelValue,
    async (open) => {
        if (open) {
            await nextTick();
            cancelButton.value?.focus();
        }
    },
    {immediate: true},
);

const emit = defineEmits<{
    confirm: [];
    cancel: [];
    'update:modelValue': [value: boolean];
}>();

function confirm(): void {
    emit('confirm');
    emit('update:modelValue', false);
}

function cancel(): void {
    emit('cancel');
    emit('update:modelValue', false);
}
</script>

<template>
    <template v-if="props.modelValue">
        <div
            class="modal modal-blur fade show d-block"
            tabindex="-1"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            :data-test="props.testPrefix ? `${props.testPrefix}-dialog` : undefined"
            @click.self="cancel"
            @keydown.esc="cancel"
        >
            <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div v-if="props.icon" class="modal-status bg-danger"></div>
                    <div class="modal-body" :class="{'text-center py-4': props.icon}">
                        <i v-if="props.icon" class="ti text-danger mb-2 confirm-icon" :class="props.icon"></i>
                        <h3 v-if="props.icon" :id="titleId">{{ props.title }}</h3>
                        <div v-else :id="titleId" class="modal-title">{{ props.title }}</div>
                        <div :class="{'text-secondary': props.icon}">
                            <slot name="message">{{ props.message }}</slot>
                        </div>
                        <slot />
                    </div>
                    <div class="modal-footer">
                        <div v-if="props.icon" class="w-100">
                            <div class="row g-2">
                                <div class="col">
                                    <button
                                        ref="cancelButton"
                                        type="button"
                                        class="btn w-100"
                                        :data-test="props.testPrefix ? `${props.testPrefix}-cancel` : undefined"
                                        @click="cancel"
                                    >
                                        {{ props.cancelLabel }}
                                    </button>
                                </div>
                                <div class="col">
                                    <button
                                        type="button"
                                        class="btn btn-danger w-100"
                                        :disabled="props.busy"
                                        :data-test="props.testPrefix ? `${props.testPrefix}-confirm` : undefined"
                                        @click="confirm"
                                    >
                                        {{ props.confirmLabel }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <template v-else>
                            <button
                                ref="cancelButton"
                                type="button"
                                class="btn btn-link link-secondary me-auto"
                                @click="cancel"
                            >
                                {{ props.cancelLabel }}
                            </button>
                            <button type="button" class="btn btn-danger" :disabled="props.busy" @click="confirm">
                                {{ props.confirmLabel }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-backdrop fade show"></div>
    </template>
</template>

<style scoped>
.confirm-icon {
    font-size: 2.5rem;
}
</style>
