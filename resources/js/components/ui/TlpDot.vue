<script setup lang="ts">
import { computed } from 'vue';

/** TLP as a single mark: the FIRST colour on a black tile; the level is in its accessible name. */
const props = defineProps<{ tlp: string }>();
const level = computed(() => props.tlp.toLowerCase().replace('+', '-'));
</script>

<template>
    <span class="tlp-dot" :class="`tlp-dot--${level}`" role="img" :title="`TLP:${tlp}`" :aria-label="`TLP:${tlp}`"></span>
</template>
