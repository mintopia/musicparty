<script setup lang="ts">
defineProps<{title: string; imageUrl: string | null; round?: boolean; imageTest?: string; titleTest?: string}>();
</script>

<template>
    <header class="detail-head">
        <img
            v-if="imageUrl"
            :src="imageUrl"
            :alt="title"
            class="detail-art"
            :class="round ? 'rounded-circle' : 'rounded'"
            width="176"
            height="176"
            :data-test="imageTest"
        />
        <div class="detail-text">
            <h1 class="detail-title" :data-test="titleTest">{{ title }}</h1>
            <slot />
        </div>
    </header>
</template>

<style scoped>
.detail-head {
    display: flex;
    align-items: center;
    gap: var(--mp-space-5);
    margin-bottom: var(--mp-space-6);
}

.detail-art {
    flex: none;
    width: 176px;
    height: 176px;
    object-fit: cover;
    box-shadow: 0 8px 24px rgb(0 0 0 / 18%);
}

.detail-text {
    display: grid;
    gap: 0.375rem;
    min-width: 0;
}

.detail-title {
    margin: 0 0 var(--mp-space-1);
    font-size: var(--mp-fs-h1);
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.02em;
    text-wrap: balance;
    overflow-wrap: anywhere;
}

@media (max-width: 575.98px) {
    .detail-head {
        gap: var(--mp-space-4);
        margin-bottom: var(--mp-space-5);
    }

    .detail-art {
        width: 104px;
        height: 104px;
    }

    .detail-title {
        font-size: var(--mp-fs-h2);
    }
}
</style>
