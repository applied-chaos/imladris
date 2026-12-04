<script setup lang="ts">
import { evidenceStatus } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof evidenceStatus }>();
</script>

<template>
    <StateBadge :spec="evidenceStatus[state]" />
</template>
