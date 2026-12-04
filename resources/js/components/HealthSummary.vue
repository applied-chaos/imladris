<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ report: App.Data.HealthReport }>();

const failing = computed(() =>
    Object.entries(props.report.checks)
        .filter(([, status]) => status === 'failing')
        .map(([name]) => name),
);
</script>

<template>
    <p v-if="failing.length === 0" data-testid="health">All dependencies reachable</p>
    <p v-else data-testid="health">Failing: {{ failing.join(', ') }}</p>
</template>
