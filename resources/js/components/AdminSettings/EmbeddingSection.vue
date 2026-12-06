<script setup lang="ts">
/* eslint-disable vue/no-mutating-props -- the Inertia form object is owned by the parent page and bound by reference */
import {ref, watch} from 'vue';
import type {InertiaForm} from '@inertiajs/vue3';
import SettingRow from '@/components/SettingRow.vue';

const props = defineProps<{
    form: InertiaForm<Record<string, string | boolean | number>>;
    code: string;
}>();

let nextKey = 0;
const sites = ref(
    String(props.form[props.code] ?? '')
        .split(/[\s,]+/)
        .filter((site) => site !== '')
        .map((value) => ({key: nextKey++, value})),
);

watch(
    sites,
    (rows) => {
        props.form[props.code] = rows
            .map((row) => row.value.trim())
            .filter((site) => site !== '')
            .join('\n');
    },
    {deep: true},
);

function addSite(): void {
    sites.value.push({key: nextKey++, value: ''});
}

function removeSite(key: number): void {
    sites.value = sites.value.filter((row) => row.key !== key);
}
</script>

<template>
    <section class="mp-sec" data-test="embedding">
        <h2>Embedding</h2>
        <ul class="embed-facts">
            <li>
                <i class="ti ti-check" aria-hidden="true"></i>
                <span>Any site can show Music Party in a frame, such as a LAN portal or a stream overlay.</span>
            </li>
            <li>
                <i class="ti ti-lock" aria-hidden="true"></i>
                <span>
                    People can sign in inside the frame only on the sites listed here. Everywhere else they get a button
                    to open Music Party in a new tab.
                </span>
            </li>
        </ul>
        <SettingRow label="Sites that allow sign-in" :for="`${code}-0`" :error="form.errors[code]" stacked>
            <div class="embed-sites">
                <div v-if="sites.length > 0" class="embed-rows">
                    <div v-for="(site, index) in sites" :key="site.key" class="embed-row" data-test="embed-site">
                        <input
                            :id="`${code}-${index}`"
                            v-model="site.value"
                            type="url"
                            class="form-control"
                            :class="{'is-invalid': form.errors[code]}"
                            :aria-label="index === 0 ? undefined : `Site ${index + 1}`"
                            placeholder="https://portal.example.com"
                            spellcheck="false"
                            autocapitalize="off"
                        />
                        <button
                            type="button"
                            class="btn btn-icon btn-ghost-secondary"
                            :aria-label="`Remove ${site.value || 'site'}`"
                            @click="removeSite(site.key)"
                        >
                            <i class="ti ti-x" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div v-else class="embed-empty" data-test="embed-empty">
                    <p>No sites listed</p>
                    <p class="embed-muted">
                        Add your event portal, for example <code>http://lan-portal.local</code>, so people can sign in
                        without leaving it.
                    </p>
                </div>
                <button type="button" class="btn btn-ghost-primary embed-add" data-test="add-site" @click="addSite">
                    <i class="ti ti-plus icon" aria-hidden="true"></i>Add site
                </button>
                <p class="embed-muted">Use <code>https://*.example.com</code> to cover every subdomain.</p>
                <p class="embed-notice">
                    <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                    <span>Signing in inside a frame needs Music Party on HTTPS.</span>
                </p>
            </div>
        </SettingRow>
    </section>
</template>

<style scoped>
.embed-facts {
    display: grid;
    gap: var(--mp-space-2);
    max-width: 65ch;
    margin: var(--mp-space-3) 0 0;
    padding: 0;
    list-style: none;
    font-size: 0.875rem;
    color: var(--tblr-secondary);
}

.embed-facts li {
    display: grid;
    grid-template-columns: 20px minmax(0, 1fr);
    gap: var(--mp-space-2);
}

.embed-facts .ti {
    font-size: 18px;
    color: var(--tblr-body-color);
}

.embed-sites,
.embed-rows {
    display: grid;
    gap: var(--mp-space-2);
    width: 100%;
}

.embed-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: var(--mp-space-2);
    align-items: center;
}

.embed-add {
    justify-self: start;
}

.embed-empty {
    display: grid;
    gap: var(--mp-space-2);
    padding: var(--mp-space-4);
    border: 1px dashed var(--tblr-border-color);
    border-radius: var(--mp-radius);
}

.embed-empty p,
.embed-muted,
.embed-notice {
    margin: 0;
}

.embed-muted {
    font-size: 0.875rem;
    color: var(--tblr-secondary);
}

.embed-muted code {
    font-size: 0.8125rem;
}

.embed-notice {
    display: flex;
    gap: var(--mp-space-2);
    font-size: 0.875rem;
}

.embed-notice .ti {
    font-size: 18px;
    color: var(--mp-text-warning);
}
</style>
