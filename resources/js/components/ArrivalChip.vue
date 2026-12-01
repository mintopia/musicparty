<script setup lang="ts">
defineProps<{title: string | null}>();
defineEmits<{dismiss: []}>();
</script>

<template>
    <div class="mp-arrival-wrap" role="status" aria-live="polite">
        <Transition name="mp-arrival">
            <div
                v-if="title !== null"
                class="toast show align-items-center border-0 mp-arrival"
                data-test="arrival-chip"
            >
                <i class="ti ti-circle-check" aria-hidden="true"></i>
                <span class="txt">
                    Your request is playing: <b>{{ title }}</b>
                </span>
                <button
                    type="button"
                    class="btn-close btn-close-white mp-arrival-close"
                    aria-label="Close"
                    data-test="arrival-chip-close"
                    @click="$emit('dismiss')"
                ></button>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.mp-arrival-wrap {
    position: fixed;
    inset-inline: 0;
    inset-block-end: 0;
    display: flex;
    justify-content: center;
    padding: var(--mp-space-4);
    pointer-events: none;
    z-index: 1090;
}

.mp-arrival {
    pointer-events: auto;
    display: flex;
    align-items: center;
    gap: var(--mp-space-3);
    max-inline-size: min(100%, 460px);
    padding: var(--mp-space-3) var(--mp-space-4);
    border-radius: var(--mp-radius-pill);
    background: var(--tblr-dark);
    color: var(--mp-deck-text);
    font-size: 0.9375rem;
    box-shadow: 0 4px 16px rgb(0 0 0 / 25%);
}

.mp-arrival .ti {
    flex: none;
    font-size: 1.125rem;
    color: var(--mp-deck-accent-live);
}

.mp-arrival b {
    font-weight: 600;
}

.mp-arrival .txt {
    min-inline-size: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mp-arrival-close {
    margin-inline-start: var(--mp-space-1);
}

.mp-arrival-enter-active,
.mp-arrival-leave-active {
    transition:
        opacity 400ms var(--mp-ease, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 400ms var(--mp-ease, cubic-bezier(0.16, 1, 0.3, 1));
}

.mp-arrival-enter-from {
    opacity: 0;
    transform: translateY(28px);
}

.mp-arrival-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

@media (prefers-reduced-motion: reduce) {
    .mp-arrival-enter-active,
    .mp-arrival-leave-active {
        transition: opacity 150ms linear;
    }

    .mp-arrival-enter-from,
    .mp-arrival-leave-to {
        transform: none;
    }
}
</style>
