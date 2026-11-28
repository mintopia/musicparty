<script setup lang="ts">
import {Head, usePage} from '@inertiajs/vue3';
import GuestLayout from '@/layouts/GuestLayout.vue';
import {redirect} from '@/routes/login';
import type {SharedProps} from '@/types';

defineProps<{providers: {code: string; name: string}[]; fromParty?: boolean}>();

const site = usePage<SharedProps>().props.site;
</script>

<template>
    <GuestLayout title="Login">
        <Head title="Login" />
        <div class="text-center">
            <h1 class="visually-hidden">Login</h1>
            <p v-if="!fromParty">Login to join the party!</p>
            <p v-for="provider in providers" :key="provider.code">
                <a :href="redirect(provider.code).url" :class="`d-block ms-auto btn btn-${provider.code}`">
                    <i :class="`icon ti ti-brand-${provider.code}`"></i>
                    Login with {{ provider.name }}
                </a>
            </p>
            <p v-if="site.terms || site.privacyPolicy" class="text-secondary small mb-0">
                <a v-if="site.terms" :href="site.terms" target="_blank" rel="noopener">Terms and Conditions</a>
                <template v-if="site.terms && site.privacyPolicy"> &middot; </template>
                <a v-if="site.privacyPolicy" :href="site.privacyPolicy" target="_blank" rel="noopener">Privacy Policy</a>
            </p>
        </div>
    </GuestLayout>
</template>
