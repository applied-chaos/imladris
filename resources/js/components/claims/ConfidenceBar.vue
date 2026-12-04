<script setup lang="ts">
defineProps<{ value: number | null }>();
</script>

<template>
    <span v-if="value !== null" class="conf" :title="`Confidence ${value} of 100`">
        <span class="conf-bar" aria-hidden="true"><i :style="{ width: `${value}%` }" /></span>{{ value }}
    </span>
    <span v-else class="muted">None</span>
</template>
