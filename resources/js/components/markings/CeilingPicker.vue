<script setup lang="ts">
import { useId } from 'vue';
import Choice from '@/components/ui/Choice.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import Term from '@/components/ui/Term.vue';
import { CEILING_HINTS, type Tlp, tlpOptions } from './markings';

const model = defineModel<Tlp>({ required: true });
defineProps<{ incidentDefault: Tlp; columns?: 2 | 5; hint?: string }>();
const name = useId();
const hintId = useId();
</script>

<template>
    <fieldset class="field plain ceiling" :aria-describedby="hintId">
        <legend class="label"><Term term="Export Ceiling" /></legend>
        <div class="grid-3" :class="columns === 2 ? 'two' : 'five'">
            <Choice v-for="option in tlpOptions" :key="option.value" v-model="model" :name="name" :value="option.value">
                <template #title><MarkingBadge kind="TLP" :value="option.value" /></template>
                {{ option.value === incidentDefault ? 'Incident default' : CEILING_HINTS[option.value] }}
            </Choice>
        </div>
        <span :id="hintId" class="hint">{{ hint ?? 'Records above the ceiling are left out and counted. Restricted Evidence is never exported.' }}</span>
    </fieldset>
</template>

<style scoped>
.ceiling legend {
    padding: 0;
    margin-bottom: 6px;
}
.two {
    grid-template-columns: repeat(2, 1fr);
}
.five {
    grid-template-columns: repeat(5, 1fr);
}
@media (max-width: 1100px) {
    .five {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
