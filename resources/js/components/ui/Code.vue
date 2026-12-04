<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { incidentPath, pathFor } from '@/lib/codes';

/** A record code; with `incident` it links to the code's page (see lib/codes.ts). */
defineProps<{ code: string; incident?: string | undefined }>();
</script>

<template>
    <Link v-if="incident && pathFor(incident, code) !== incidentPath(incident)" class="code nowrap" :href="pathFor(incident, code)">{{ code }}</Link>
    <span v-else class="code nowrap">{{ code }}</span>
</template>
