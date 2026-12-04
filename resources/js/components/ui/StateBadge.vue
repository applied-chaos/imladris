<script setup lang="ts">
import type { BadgeSpec } from '@/lib/states';
import Badge from './Badge.vue';

defineProps<{ spec: BadgeSpec; square?: boolean }>();
</script>

<template>
    <Badge :tone="spec.tone === 'plain' ? undefined : spec.tone" :icon="spec.icon" :square="square">{{ spec.label }}</Badge>
</template>
