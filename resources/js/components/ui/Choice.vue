<script setup lang="ts">
import { useId } from 'vue';

const model = defineModel<string>({ required: true });
const id = useId();
defineProps<{ name: string; value: string }>();
</script>

<template>
    <label class="choice" :for="id" :class="{ 'is-checked': model === value }">
        <input :id="id" v-model="model" type="radio" :name="name" :value="value" />
        <div><b><slot name="title" /></b><span><slot /></span></div>
    </label>
</template>
