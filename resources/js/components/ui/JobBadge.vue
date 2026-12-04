<script setup lang="ts">
import { job } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof job }>();
</script>

<template>
    <StateBadge :spec="job[state]" />
</template>
