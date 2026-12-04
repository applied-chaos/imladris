<script setup lang="ts">
import { tokenStatus } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof tokenStatus }>();
</script>

<template>
    <StateBadge :spec="tokenStatus[state]" />
</template>
