<script setup lang="ts">
import {ref, watch} from 'vue';

const props = withDefaults(
    defineProps<{
        score: number;
        vote?: number | null;
        canDownvote?: boolean;
        label?: string;
        prominent?: boolean;
    }>(),
    {vote: 0, canDownvote: false, label: undefined, prominent: false},
);

const emit = defineEmits<{vote: [value: -1 | 0 | 1]}>();

const castDirection = ref<number | null>(null);
const scoreDirection = ref<'up' | 'down'>('up');

watch(
    () => props.vote,
    (next, previous) => {
        if (next && next !== previous) {
            castDirection.value = next;
        }
    },
);

watch(
    () => props.score,
    (next, previous) => {
        scoreDirection.value = next >= previous ? 'up' : 'down';
    },
);
</script>

<template>
    <div class="vote-control btn-list flex-nowrap justify-content-center align-items-center gap-1">
        <template v-if="canDownvote">
            <button
                type="button"
                class="btn btn-sm btn-link vote-button"
                :aria-label="label ? `Upvote ${label}` : 'Upvote'"
                :aria-pressed="vote === 1"
                data-test="upvote"
                @click="emit('vote', vote === 1 ? 0 : 1)"
            >
                <i
                    class="icon ti"
                    :class="[
                        vote === 1 ? 'ti-arrow-big-up-filled text-success' : 'ti-arrow-big-up',
                        {'is-cast': castDirection === 1 && vote === 1},
                    ]"
                    @animationend="castDirection = null"
                ></i>
            </button>
            <span class="vote-score">
                <Transition :name="`score-${scoreDirection}`">
                    <span :key="score" class="vote-score-value" data-test="score">{{ score }}</span>
                </Transition>
            </span>
            <button
                type="button"
                class="btn btn-sm btn-link vote-button"
                :class="{'vote-down-prominent': prominent}"
                :aria-label="
                    prominent
                        ? label
                            ? `Vote it down: ${label}`
                            : 'Vote it down'
                        : label
                          ? `Downvote ${label}`
                          : 'Downvote'
                "
                :aria-pressed="vote === -1"
                data-test="downvote"
                @click="emit('vote', vote === -1 ? 0 : -1)"
            >
                <i
                    class="icon ti"
                    :class="[
                        vote === -1 ? 'ti-arrow-big-down-filled text-danger' : 'ti-arrow-big-down',
                        {'is-cast': castDirection === -1 && vote === -1},
                    ]"
                    @animationend="castDirection = null"
                ></i>
                <span v-if="prominent" class="vote-down-text" data-test="vote-down-text">{{
                    vote === -1 ? 'Voted down' : 'Vote it down'
                }}</span>
            </button>
        </template>
        <template v-else>
            <button
                type="button"
                class="btn btn-sm btn-link vote-button"
                :aria-label="label ? `Like ${label}` : 'Like'"
                :aria-pressed="vote === 1"
                data-test="heart"
                @click="emit('vote', vote === 1 ? 0 : 1)"
            >
                <i
                    class="icon ti"
                    :class="[
                        vote === 1 ? 'ti-heart-filled text-success' : 'ti-heart',
                        {'is-cast': castDirection === 1 && vote === 1},
                    ]"
                    @animationend="castDirection = null"
                ></i>
            </button>
            <span class="vote-score">
                <Transition :name="`score-${scoreDirection}`">
                    <span :key="score" class="vote-score-value" data-test="score">{{ score }}</span>
                </Transition>
            </span>
        </template>
    </div>
</template>

<style scoped>
.vote-button,
.vote-button:hover,
.vote-button:focus,
.vote-button:active {
    text-decoration: none;
}

.vote-button {
    min-width: 28px;
    min-height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.vote-score {
    display: inline-grid;
    min-width: 1.5ch;
    overflow: hidden;
    text-align: center;
    font-variant-numeric: tabular-nums;
}

.vote-score-value {
    grid-area: 1 / 1;
}

.is-cast {
    animation: vote-press 220ms cubic-bezier(0.2, 0.8, 0.2, 1);
}

@keyframes vote-press {
    50% {
        transform: scale(1.15);
    }
}

.score-up-enter-active,
.score-up-leave-active,
.score-down-enter-active,
.score-down-leave-active {
    transition:
        opacity 160ms cubic-bezier(0.2, 0.8, 0.2, 1),
        transform 160ms cubic-bezier(0.2, 0.8, 0.2, 1);
}

.score-up-enter-from,
.score-down-leave-to {
    opacity: 0;
    transform: translateY(60%);
}

.score-up-leave-to,
.score-down-enter-from {
    opacity: 0;
    transform: translateY(-60%);
}

@media (prefers-reduced-motion: reduce) {
    .is-cast {
        animation: none;
    }

    .score-up-enter-active,
    .score-up-leave-active,
    .score-down-enter-active,
    .score-down-leave-active {
        transition: none;
    }
}

@media (pointer: coarse) {
    .vote-button {
        min-width: 44px;
        min-height: 44px;
    }
}
</style>
