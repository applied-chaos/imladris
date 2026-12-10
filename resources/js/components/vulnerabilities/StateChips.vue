<script setup lang="ts">
import { computed } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import { dimensionLabels, stateChips } from '@/lib/vulnerabilities';

const props = defineProps<{ states: App.Data.VulnerabilityStateData[] }>();
const chips = computed(() => stateChips(props.states));
</script>

<template>
    <div class="chips">
        <div v-for="chip in chips" :key="chip.dimension">
            <span class="muted">{{ dimensionLabels[chip.dimension] }}:</span>
            <Badge :tone="chip.tone" :icon="chip.icon">{{ chip.label }}</Badge>
            <Badge v-if="chip.conflicts > 0" tone="bad" title="Other Incidents accepted a different reading">Conflict</Badge>
            <Badge v-if="chip.pending > 0" tone="proposed" title="Proposals waiting for review">{{ chip.pending }} to review</Badge>
        </div>
    </div>
</template>

<style scoped>
.chips { display: grid; gap: 4px; }
.chips > div { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 6px; }
</style>
