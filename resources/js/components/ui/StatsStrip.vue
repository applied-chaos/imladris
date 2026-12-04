<script setup lang="ts">
defineProps<{ label: string }>();
</script>

<template>
    <div class="stats" :aria-label="label"><slot /></div>
</template>
