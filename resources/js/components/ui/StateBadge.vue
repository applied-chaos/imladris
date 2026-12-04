<script setup lang="ts" generic="Table extends Record<string, BadgeSpec>">
import type { BadgeSpec } from '@/lib/states';
import Badge from './Badge.vue';

/** One badge for every state vocabulary: pass the table from `lib/states` and a key of it. */
const props = defineProps<{ table: Table; state: keyof Table & string; square?: boolean }>();
const spec = (): BadgeSpec => props.table[props.state] as BadgeSpec;
</script>

<template>
    <Badge :tone="spec().tone === 'plain' ? undefined : spec().tone" :icon="spec().icon" :square="square">{{ spec().label }}</Badge>
</template>
