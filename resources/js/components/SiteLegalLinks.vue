<script setup lang="ts">
import {usePage} from '@inertiajs/vue3';
import {computed} from 'vue';
import type {SharedProps} from '@/types';

const page = usePage<SharedProps>();
const site = computed(() => page.props.site);
</script>

<template>
    <p v-if="site.terms || site.privacyPolicy" class="ae-footer__site-links">
        <a v-if="site.terms" :href="site.terms" target="_blank" rel="noopener">Terms and Conditions</a>
        <template v-if="site.terms && site.privacyPolicy"> &middot; </template>
        <a v-if="site.privacyPolicy" :href="site.privacyPolicy" target="_blank" rel="noopener">Privacy Policy</a>
    </p>
</template>
