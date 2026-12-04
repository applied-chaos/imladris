<script setup lang="ts">
withDefaults(defineProps<{ value: string; length?: number }>(), { length: 12 });
</script>

<template>
    <span class="hash mono" :title="value">{{ value.slice(0, length) }}</span>
</template>
