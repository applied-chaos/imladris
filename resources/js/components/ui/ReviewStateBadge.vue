<script setup lang="ts">
import { reviewState } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof reviewState }>();
</script>

<template>
    <StateBadge :spec="reviewState[state]" />
</template>
