<script setup lang="ts">
export interface SegOption {
    value: string;
    label: string;
    count?: number;
}

const model = defineModel<string>({ required: true });
defineProps<{ options: SegOption[]; label: string }>();
</script>

<template>
    <fieldset class="seg">
        <legend class="sr">{{ label }}</legend>
        <button v-for="option in options" :key="option.value" type="button" :aria-pressed="model === option.value" @click="model = option.value">
            {{ option.label }} <span v-if="option.count !== undefined" class="n">{{ option.count }}</span>
        </button>
    </fieldset>
</template>
