<script setup lang="ts">
import Avatar from './Avatar.vue';

defineProps<{ username: string; avatarUrl?: string | null | undefined }>();
</script>

<template>
    <span class="author"><Avatar :username="username" :src="avatarUrl" />{{ username }}</span>
</template>
