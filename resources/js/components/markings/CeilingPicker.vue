<script setup lang="ts">
import { useId } from 'vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import { CEILING_HINTS, TLP_OPTIONS } from './markings';

const model = defineModel<string>({ required: true });
defineProps<{ incidentDefault: string; columns?: 2 | 5; hint?: string }>();
const name = useId();
const hintId = useId();
</script>

<template>
    <fieldset class="field ceiling" :aria-describedby="hintId">
        <legend class="label">Export Ceiling</legend>
        <div class="grid-3" :class="columns === 2 ? 'two' : 'five'">
            <label v-for="option in TLP_OPTIONS" :key="option.value" class="choice" :class="{ 'is-checked': model === option.value }">
                <input v-model="model" type="radio" :name="name" :value="option.value" />
                <span class="grow">
                    <b><MarkingBadge kind="TLP" :value="option.value" /></b>
                    <span>{{ option.value === incidentDefault ? 'Incident default' : CEILING_HINTS[option.value] }}</span>
                </span>
            </label>
        </div>
        <span :id="hintId" class="hint">{{ hint ?? 'Records above the ceiling are left out and counted. Restricted Evidence is never exported.' }}</span>
    </fieldset>
</template>

<style scoped>
.ceiling {
    border: 0;
    padding: 0;
    margin: 0;
}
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
