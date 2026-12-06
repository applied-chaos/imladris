<script setup lang="ts">
import Badge from '@/components/ui/Badge.vue';

defineProps<{ category: string | null; retired: boolean }>();
</script>

<template>
    <span v-if="category !== null" class="category-label" data-testid="category">
        <Badge tone="plain" icon="tag">{{ category }}</Badge>
        <span v-if="retired" class="muted small"> (retired)</span>
    </span>
    <span v-else class="muted small">None</span>
</template>
