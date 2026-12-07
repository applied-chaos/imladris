<script setup lang="ts">
defineProps<{ count: number }>();
const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <details class="more" :open="open" @toggle="open = ($event.target as HTMLDetailsElement).open">
        <summary class="more-toggle">More fields <span class="muted small">{{ count }} optional</span></summary>
        <div class="form-grid more-body"><slot /></div>
    </details>
</template>

<style scoped>
.more-toggle { cursor: pointer; font-weight: 500; padding: 6px 0; min-height: 36px; display: flex; align-items: center; }
.more-body { margin-top: 12px; }
.more-toggle .muted { margin-left: 8px; font-weight: 400; }
</style>
