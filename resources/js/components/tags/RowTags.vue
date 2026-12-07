<script setup lang="ts">
import { computed } from 'vue';
import { colouredTags } from '@/lib/tags';
import TagChips from './TagChips.vue';

/** A list row's Tags: coloured ones only, the first two then +N. The record view shows them all. */
const props = defineProps<{ tags: readonly App.Data.TagData[] }>();

const SHOWN = 2;
const coloured = computed(() => colouredTags(props.tags));
const rest = computed(() => coloured.value.slice(SHOWN));
</script>

<template>
    <span v-if="coloured.length > 0" class="row-tags">
        <TagChips :tags="coloured.slice(0, SHOWN)" />
        <span v-if="rest.length > 0" class="more" :title="rest.map((t) => t.name).join(', ')">+{{ rest.length }}</span>
    </span>
</template>

<style scoped>
.row-tags { display: inline-flex; align-items: center; gap: 4px; vertical-align: middle; }
.row-tags :deep(.tag-chips) { flex-wrap: nowrap; }
.more { font-size: var(--t-xs); color: var(--text-3); }
</style>
