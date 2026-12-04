<script setup lang="ts">
import { stance } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof stance }>();
</script>

<template>
    <StateBadge :spec="stance[state]" />
</template>
