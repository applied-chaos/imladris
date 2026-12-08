<script setup lang="ts">
import { initials } from '@/lib/format';

/** A person's picture when `src` is given, else their initials. */
defineProps<{ username: string; large?: boolean; xl?: boolean; src?: string | null | undefined }>();
</script>

<template>
    <span class="avatar" :class="{ 'avatar--lg': large, 'avatar--xl': xl }" aria-hidden="true"><img v-if="src" :src="src" alt="" /><template v-else>{{ initials(username) }}</template></span>
</template>
