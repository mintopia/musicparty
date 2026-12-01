<script setup lang="ts">
import {Head} from '@inertiajs/vue3';
import GuestLayout from '@/layouts/GuestLayout.vue';
import {redirect} from '@/routes/login';

defineProps<{providers: {code: string; name: string}[]; fromParty?: boolean}>();
</script>

<template>
    <GuestLayout title="Log in">
        <Head title="Log in" />
        <div class="text-center">
            <h1 class="visually-hidden">Log in</h1>
            <p v-if="!fromParty">Log in to join the party.</p>
            <p v-for="provider in providers" :key="provider.code">
                <a :href="redirect(provider.code).url" :class="`d-block ms-auto btn btn-${provider.code}`">
                    <i :class="`icon ti ti-brand-${provider.code}`"></i>
                    Log in with {{ provider.name }}
                </a>
            </p>
        </div>
    </GuestLayout>
</template>
