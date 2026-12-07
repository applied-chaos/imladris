<script setup lang="ts">
import Icon from './Icon.vue';
import type { IconId } from './icons';

/** `level` 3 inside a section that already has an h2. */
withDefaults(defineProps<{ title: string; icon?: IconId; level?: 2 | 3 }>(), { level: 2 });
</script>

<template>
    <div class="empty">
        <Icon v-if="icon" :name="icon" size="lg" />
        <component :is="`h${level}`" class="empty-title">{{ title }}</component>
        <p v-if="$slots.default"><slot /></p>
        <slot name="action" />
    </div>
</template>
