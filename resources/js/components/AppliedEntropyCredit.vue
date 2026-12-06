<script setup lang="ts">
import markDark from '@/../img/mark-small-reversed.svg';
import markLight from '@/../img/mark-small.svg';

defineProps<{onDark?: boolean}>();
</script>

<template>
    <a class="ae-credit" href="https://musicparty.appliedentropy.dev/">
        <img v-if="onDark" class="ae-credit__mark" :src="markDark" alt="" width="20" height="24" />
        <template v-else>
            <img class="ae-credit__mark ae-footer__mark--light" :src="markLight" alt="" width="20" height="24" />
            <img class="ae-credit__mark ae-footer__mark--dark" :src="markDark" alt="" width="20" height="24" />
        </template>
        An Applied Entropy project
    </a>
</template>
