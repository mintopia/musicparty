<script setup lang="ts">
import {requestAnnouncement} from '@/composables/useRequestConfirmation';
</script>

<template>
    <div class="visually-hidden" role="status" aria-live="polite" data-test="request-announcer">
        {{ requestAnnouncement }}
    </div>
</template>
