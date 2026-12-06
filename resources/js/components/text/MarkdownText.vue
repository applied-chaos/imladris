<script setup lang="ts">
import { watchEffect } from 'vue';
import Markdown from './Markdown.vue';
import { useMarkdownPreview } from './preview';

// For snapshots that store only the source text (a Report's statements); records with a `*_html` sibling use Markdown.vue.
const props = defineProps<{ text: string }>();
const { state, load } = useMarkdownPreview();

watchEffect(() => {
    void load(props.text);
});
</script>

<template>
    <Markdown v-if="state.status === 'ready'" :html="state.html" />
    <p v-else-if="state.status === 'error'" class="detail">{{ text }}</p>
</template>
