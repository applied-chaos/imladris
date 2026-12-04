<script setup lang="ts">
import HealthSummary from '@/components/HealthSummary.vue';

defineProps<{ health: App.Data.HealthReport }>();
</script>

<template>
    <main>
        <h1>imladris</h1>
        <HealthSummary :report="health" />
    </main>
</template>
