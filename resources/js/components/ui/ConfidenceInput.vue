<script setup lang="ts">
import { confidenceScore } from '@/components/observations/kinds';

const model = defineModel<number | null>({ required: true });
defineProps<{ id: string; describedBy?: string; invalid?: boolean }>();

// STIX bands: Low 1-29, Med 30-69, High 70-100.
const presets = [
    { label: 'Low', score: confidenceScore.low, min: 1, max: 29 },
    { label: 'Med', score: confidenceScore.med, min: 30, max: 69 },
    { label: 'High', score: confidenceScore.high, min: 70, max: 100 },
];

const inBand = (p: { min: number; max: number }): boolean => model.value !== null && model.value >= p.min && model.value <= p.max;

function onInput(event: Event): void {
    const raw = (event.target as HTMLInputElement).value.trim();
    model.value = raw === '' ? null : Number(raw);
}
</script>

<template>
    <div class="confidence">
        <input :id="id" class="input mono" :class="{ 'is-invalid': invalid }" type="number" min="0" max="100" step="1" inputmode="numeric" :value="model ?? ''" :aria-describedby="describedBy" :aria-invalid="invalid" @input="onInput" />
        <fieldset class="seg" aria-label="Confidence presets">
            <legend class="sr">Confidence presets</legend>
            <button v-for="p in presets" :key="p.label" type="button" :aria-pressed="inBand(p)" :title="`${p.min} to ${p.max}`" @click="model = p.score">{{ p.label }}</button>
        </fieldset>
    </div>
</template>

<style scoped>
.confidence { display: flex; align-items: center; gap: 8px; }
.confidence .input { width: 6.5em; }
</style>
