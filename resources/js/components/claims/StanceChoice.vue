<script setup lang="ts">
import { useId } from 'vue';
import Choice from '@/components/ui/Choice.vue';
import Term from '@/components/ui/Term.vue';

/** The Stance radios every Citation form shares; Context is not offered where a form cannot send it. */
const model = defineModel<'supports' | 'refutes'>({ required: true });
defineProps<{ supportsOnly?: boolean; disabled?: boolean }>();
const name = useId();
const labelId = useId();
</script>

<template>
    <div class="field">
        <span :id="labelId" class="label"><Term term="Stance" /></span>
        <span v-if="supportsOnly" class="badge badge--ok badge--square badge--start">Supports</span>
        <div v-else class="row" role="radiogroup" :aria-labelledby="labelId">
            <Choice v-model="model" class="choice--tight" :name="name" value="supports" :disabled="disabled"><template #title>Supports</template></Choice>
            <Choice v-model="model" class="choice--tight" :name="name" value="refutes" :disabled="disabled"><template #title>Refutes</template></Choice>
        </div>
    </div>
</template>
