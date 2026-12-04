<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; hint?: string; error?: string | undefined; optional?: boolean }>();
const id = useId();
</script>

<template>
    <div class="field">
        <label class="label" :for="id">{{ label }} <span v-if="optional" class="opt">optional</span></label>
        <slot :id="id" :described-by="`${id}-d`" :invalid="error !== undefined" />
        <span v-if="error" :id="`${id}-d`" class="error-text">{{ error }}</span>
        <span v-else-if="hint" :id="`${id}-d`" class="hint">{{ hint }}</span>
    </div>
</template>
