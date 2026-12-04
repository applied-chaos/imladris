<script setup lang="ts">
import Icon from './Icon.vue';

defineProps<{ label: string }>();
defineEmits<{ remove: [] }>();
</script>

<template>
    <span class="filter-chip is-set">{{ label }}<button type="button" :aria-label="`Remove filter ${label}`" @click="$emit('remove')"><Icon name="x" size="sm" /></button></span>
</template>
