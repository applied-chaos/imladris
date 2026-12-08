<script setup lang="ts">
import Icon from './Icon.vue';
import type { IconId } from './icons';

export type Tone = 'ok' | 'warn' | 'bad' | 'info' | 'accent' | 'plain' | 'proposed';

defineProps<{ tone?: Tone | undefined; icon?: IconId | undefined; square?: boolean | undefined }>();
</script>

<template>
    <span class="badge" :class="[tone && tone !== 'plain' ? `badge--${tone}` : tone === 'plain' ? 'badge--plain' : '', { 'badge--square': square }]">
        <Icon v-if="icon" :name="icon" /><slot />
    </span>
</template>
