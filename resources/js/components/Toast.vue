<script setup lang="ts">
import {usePage} from '@inertiajs/vue3';
import {computed, onBeforeUnmount, ref, watch} from 'vue';
import type {SharedProps} from '@/types';

const props = withDefaults(
    defineProps<{
        autoDismissMs?: number;
        message?: string | null;
        variant?: 'success' | 'danger' | 'info' | 'warning' | 'dark';
        actionLabel?: string;
    }>(),
    {autoDismissMs: 0, message: undefined, variant: 'danger', actionLabel: undefined},
);
const emit = defineEmits<{dismiss: []; action: []}>();

const page = usePage<SharedProps>();
const dismissed = ref(new Set<string>());
const timers: ReturnType<typeof setTimeout>[] = [];

const levels = [
    {key: 'success', cls: 'text-bg-success'},
    {key: 'error', cls: 'text-bg-danger'},
    {key: 'info', cls: 'text-bg-info'},
    {key: 'warning', cls: 'text-bg-warning'},
] as const;

const toasts = computed(() =>
    props.message !== undefined
        ? props.message
            ? [{key: 'message', cls: `text-bg-${props.variant}`, text: props.message}]
            : []
        : levels.flatMap(({key, cls}) => {
              const text = page.props.flash[key];
              return text && !dismissed.value.has(key) ? [{key, cls, text}] : [];
          }),
);

function dismiss(key: string): void {
    if (key === 'message') {
        emit('dismiss');
        return;
    }
    dismissed.value = new Set([...dismissed.value, key]);
}

watch(
    () => JSON.stringify(page.props.flash),
    () => {
        dismissed.value = new Set();
        if (props.autoDismissMs > 0) {
            levels.forEach(({key}) => {
                if (page.props.flash[key]) {
                    timers.push(setTimeout(() => dismiss(key), props.autoDismissMs));
                }
            });
        }
    },
    {immediate: true},
);

onBeforeUnmount(() => timers.forEach(clearTimeout));
</script>

<template>
    <div class="toast-container position-fixed top-0 end-0 p-3">
        <TransitionGroup name="mp-toast">
            <div
                v-for="toast in toasts"
                :key="toast.key"
                class="toast show align-items-center border-0"
                :class="[toast.cls, {'mp-toast-chip': toast.cls === 'text-bg-dark'}]"
                role="alert"
            >
                <div class="d-flex">
                    <div class="toast-body">
                        <slot v-if="toast.key === 'message'">{{ toast.text }}</slot>
                        <template v-else>{{ toast.text }}</template>
                    </div>
                    <button
                        v-if="toast.key === 'message' && actionLabel"
                        type="button"
                        class="mp-toast-action"
                        data-test="toast-action"
                        @click="emit('action')"
                    >
                        {{ actionLabel }}
                    </button>
                    <button
                        type="button"
                        class="btn-close me-2 m-auto"
                        :class="{'btn-close-white': toast.cls !== 'text-bg-warning' && toast.cls !== 'text-bg-info'}"
                        aria-label="Close"
                        @click="dismiss(toast.key)"
                    ></button>
                </div>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.mp-toast-chip {
    box-shadow: 0 4px 16px rgb(0 0 0 / 25%);
}

.mp-toast-enter-active {
    transition:
        opacity 200ms cubic-bezier(0.2, 0.8, 0.2, 1),
        transform 200ms cubic-bezier(0.2, 0.8, 0.2, 1);
}

.mp-toast-leave-active {
    transition: opacity 150ms cubic-bezier(0.2, 0.8, 0.2, 1);
}

.mp-toast-enter-from {
    opacity: 0;
    transform: translateY(8px);
}

.mp-toast-leave-to {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    .mp-toast-enter-active,
    .mp-toast-leave-active {
        transition: opacity 150ms linear;
    }

    .mp-toast-enter-from {
        transform: none;
    }
}

.mp-toast-action {
    align-self: center;
    background: none;
    border: 0;
    color: inherit;
    font-weight: 600;
    text-decoration: underline;
    padding: var(--mp-space-2) var(--mp-space-3);
    min-block-size: 44px;
}

.mp-toast-action:focus-visible {
    outline: 2px solid currentcolor;
    outline-offset: -2px;
}
</style>
