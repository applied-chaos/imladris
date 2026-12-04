<script setup lang="ts">
import type { Tone } from '@/lib/states';
import Icon from './Icon.vue';
import type { IconId } from './icons';

defineProps<{ tone?: Tone | undefined; icon?: IconId | undefined; square?: boolean | undefined }>();
</script>

<template>
    <span class="badge" :class="[tone && tone !== 'plain' ? `badge--${tone}` : tone === 'plain' ? 'badge--plain' : '', { 'badge--square': square }]">
        <Icon v-if="icon" :name="icon" /><slot />
    </span>
</template>
