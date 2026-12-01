<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import {homeCrumbs} from '@/lib/breadcrumbs';
import {Head, useForm} from '@inertiajs/vue3';
import {computed} from 'vue';
import DeleteConfirmCard from '@/components/DeleteConfirmCard.vue';
import PageHead from '@/components/PageHead.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {destroy} from '@/routes/linkedaccounts';
import {profile} from '@/routes/user';

const props = defineProps<{
    account: {
        id: number;
        providerName: string;
        providerCode?: string | null;
        name?: string | null;
        usedForLogin?: boolean;
    };
    otherLogins?: string[];
    parties?: {code: string; name: string}[];
}>();

const partyNames = computed(() => (props.parties ?? []).map((party) => party.name));
const otherLoginText = computed(() => (props.otherLogins ?? []).join(' and '));

const form = useForm({});

function submit(): void {
    form.delete(destroy(props.account.id).url);
}
</script>

<template>
    <AppLayout :title="`Unlink ${account.providerName}`">
        <template #breadcrumbs>
            <Breadcrumbs
                :items="[
                    ...homeCrumbs(),
                    {label: 'Profile', href: profile().url},
                    {label: `Unlink ${account.providerName}`},
                ]"
            />
        </template>
        <Head :title="`Unlink ${account.providerName}`" />
        <div class="mp-narrow">
            <PageHead :title="`Unlink ${account.providerName}`" summary="Check what changes before you confirm." />

            <DeleteConfirmCard
                class="mp-dialog"
                :centered="false"
                :cancel-href="profile().url"
                cancel-label="Keep linked"
                :confirm-label="`Unlink ${account.providerName}`"
                :disabled="form.processing"
                @submit="submit"
            >
                <h2 class="h3 text-center">
                    Unlink {{ account.providerName }}<template v-if="account.name"> from {{ account.name }}</template
                    >?
                </h2>
                <template v-if="account.providerCode === 'spotify'">
                    <p v-if="partyNames.length > 0" class="text-secondary" data-test="unlink-parties">
                        Music Party will stop playing on your Spotify. Parties you host can't play until you link
                        Spotify again, but keep their queue and requests:
                        <b v-for="(name, index) in partyNames" :key="name"
                            >{{ name }}<template v-if="index < partyNames.length - 1">, </template></b
                        >.
                    </p>
                    <p v-else class="text-secondary" data-test="unlink-parties">
                        Music Party will stop playing on your Spotify. You don't host any parties that use Spotify yet,
                        and you'll need to link it again before you create one.
                    </p>
                </template>
                <p v-else-if="account.providerCode === 'spotifysearch'" class="text-secondary">
                    Search will use your Playback link instead. You'll need both Spotify links again before you create a
                    party.
                </p>
                <p v-if="account.usedForLogin" class="text-secondary" data-test="unlink-login">
                    You will no longer be able to log in with {{ account.providerName }}.
                </p>
                <p class="text-secondary mb-0" data-test="unlink-unaffected">
                    <template v-if="otherLoginText">You can still log in with {{ otherLoginText }}.</template>
                    <template v-else>Your other linked accounts aren't affected.</template>
                </p>
            </DeleteConfirmCard>
        </div>
    </AppLayout>
</template>
