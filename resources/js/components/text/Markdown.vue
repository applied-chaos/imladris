<script setup lang="ts">
withDefaults(defineProps<{ html: string; clamp?: boolean }>(), { clamp: false });
</script>

<template>
    <!-- Trusted only because the server (App\Text\Markdown) escapes raw HTML and drops unsafe links; never pass any other string. -->
    <div class="prose md" :class="{ clamp }" v-html="html"></div>
</template>
