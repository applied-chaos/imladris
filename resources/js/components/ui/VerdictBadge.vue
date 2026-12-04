<script setup lang="ts">
import { verdict } from '@/lib/states';
import StateBadge from './StateBadge.vue';

defineProps<{ state: keyof typeof verdict }>();
</script>

<template>
    <StateBadge :spec="verdict[state]" />
</template>
