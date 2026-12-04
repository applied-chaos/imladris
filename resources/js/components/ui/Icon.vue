<script setup lang="ts">
import type { IconId } from './icons';

defineProps<{ name: IconId; size?: 'sm' | 'lg' }>();
</script>

<template>
    <svg class="icon" :class="size && `icon--${size}`" aria-hidden="true" focusable="false"><use :href="`/icons.svg#${name}`" /></svg>
</template>
