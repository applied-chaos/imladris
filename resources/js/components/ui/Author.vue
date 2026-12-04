<script setup lang="ts">
import Avatar from './Avatar.vue';

defineProps<{ username: string }>();
</script>

<template>
    <span class="author"><Avatar :username="username" />{{ username }}</span>
</template>
