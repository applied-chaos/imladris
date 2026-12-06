<script setup lang="ts">
import { tagClass } from '@/lib/tags';

defineProps<{ tags: readonly App.Data.TagData[] }>();
</script>

<template>
    <span v-if="tags.length > 0" class="tag-chips">
        <span v-for="tag in tags" :key="tag.name" class="tag-chip" :class="tagClass(tag.color)" :data-colour="tag.color ?? 'none'">{{ tag.name }}</span>
    </span>
</template>
