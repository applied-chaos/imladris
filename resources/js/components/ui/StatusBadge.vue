<script setup lang="ts">
import { incidentStatus } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof incidentStatus }>();
</script>

<template>
    <StateBadge :spec="incidentStatus[state]" />
</template>
