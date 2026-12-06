<script setup lang="ts">
import AppliedEntropyCredit from '@/components/AppliedEntropyCredit.vue';
</script>

<template>
    <div class="ae-footer__stack">
        <div class="ae-footer__pair">
            <slot />
            <p class="ae-footer__meta">
                <a href="https://github.com/mintopia/musicparty">Source</a>
                <span class="ae-footer__dot" aria-hidden="true">&middot;</span>
                <span class="ae-footer__legal">&copy; 2026 &middot; MIT licence</span>
            </p>
        </div>
        <AppliedEntropyCredit class="ae-footer__credit d-lg-none" />
    </div>
</template>
