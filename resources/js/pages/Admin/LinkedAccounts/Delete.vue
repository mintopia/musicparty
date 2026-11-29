<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {adminUserCrumbs} from '@/lib/breadcrumbs';
import {Head, useForm} from '@inertiajs/vue3';
import DeleteConfirmCard from '@/components/DeleteConfirmCard.vue';
import PageHead from '@/components/PageHead.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    user: {id: number; nickname: string};
    account: {id: number; provider: string};
}>();

const form = useForm({});

function submit(): void {
    form.delete(`/admin/users/${props.user.id}/accounts/${props.account.id}`);
}
</script>

<template>
    <AppLayout :title="`Remove linked ${account.provider} account`">
        <template #breadcrumbs>
            <Breadcrumbs :items="[...adminUserCrumbs(user), {label: `Remove linked ${account.provider} account`}]" />
        </template>
        <Head :title="`Remove linked ${account.provider} account`" />
        <div class="mp-narrow mp-touch">
            <PageHead :title="`Remove linked ${account.provider} account`" />
            <DeleteConfirmCard
                class="mx-auto"
                style="max-inline-size: 36rem"
                :cancel-href="`/admin/users/${user.id}`"
                confirm-label="Delete"
                :disabled="form.processing"
                @submit="submit"
            >
                <p class="mb-0">
                    Are you sure you want to delete this <strong>{{ account.provider }}</strong> account?
                </p>
            </DeleteConfirmCard>
        </div>
    </AppLayout>
</template>
