<script setup lang="ts">
import { computed, ref } from 'vue';

/** A Citation excerpt clamped to three lines, with Show to read it whole. */
const props = defineProps<{ text: string }>();
const open = ref(false);
const long = computed(() => props.text.length > 180 || props.text.split('\n').length > 3);
</script>

<template>
    <span class="sub excerpt-wrap">
        <span class="excerpt mono" :class="{ 'is-clamped': long && !open }">{{ text }}</span>
        <button v-if="long" type="button" class="link-btn excerpt-toggle" :aria-expanded="open" @click="open = !open">{{ open ? 'Hide' : 'Show' }}</button>
    </span>
</template>

<style scoped>
.excerpt { display: block; white-space: pre-wrap; overflow-wrap: anywhere; }
.excerpt.is-clamped { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; line-clamp: 3; overflow: hidden; }
.excerpt-toggle { margin-top: 2px; padding: 0; border: 0; background: none; color: var(--accent-text); font-size: var(--t-xs); text-decoration: underline; cursor: pointer; }
</style>
