<script setup lang="ts">
import Icon from './Icon.vue';
import type { IconId } from './icons';

defineProps<{ title: string; icon?: IconId }>();
</script>

<template>
    <div class="empty">
        <Icon v-if="icon" :name="icon" size="lg" />
        <h3>{{ title }}</h3>
        <p v-if="$slots.default"><slot /></p>
        <slot name="action" />
    </div>
</template>
