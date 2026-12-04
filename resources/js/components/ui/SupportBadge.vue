<script setup lang="ts">
import { supportState } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof supportState }>();
</script>

<template>
    <StateBadge :spec="supportState[state]" />
</template>
