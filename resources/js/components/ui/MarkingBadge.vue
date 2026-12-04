<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ kind: 'TLP' | 'PAP'; value: string; inheritedFrom?: string | undefined }>();

const tone = computed(() => {
    const value = props.value.toUpperCase();
    return value.startsWith('AMBER+STRICT') ? 'amber-strict' : value.toLowerCase();
});
</script>

<template>
    <span class="mk" :class="[`mk--${tone}`, { 'is-inherited': inheritedFrom !== undefined }]" :title="inheritedFrom === undefined ? undefined : `Inherited from ${inheritedFrom}`">{{ kind }}:{{ value }}</span>
</template>
