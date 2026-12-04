<script setup lang="ts" generic="V extends string">
import { useId } from 'vue';

const model = defineModel<V>({ required: true });
const id = useId();
defineProps<{ name: string; value: V; disabled?: boolean }>();
</script>

<template>
    <label class="choice" :for="id" :class="{ 'is-checked': model === value, 'is-disabled': disabled }">
        <input :id="id" v-model="model" type="radio" :name="name" :value="value" :disabled="disabled" />
        <div><b><slot name="title" /></b><span><slot /></span></div>
    </label>
</template>
