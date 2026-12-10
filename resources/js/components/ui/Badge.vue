<script setup lang="ts">
import { computed } from 'vue';
import Icon from './Icon.vue';
import type { IconId } from './icons';

export type Tone = 'ok' | 'warn' | 'bad' | 'info' | 'accent' | 'plain' | 'proposed';

const props = defineProps<{ tone?: Tone | undefined; icon?: IconId | undefined; square?: boolean | undefined }>();

// A semantic tone is a state, and DESIGN.md's Icon And Word Rule never lets colour carry a state alone.
const toneIcons: Partial<Record<Tone, IconId>> = { ok: 'check', warn: 'alert', bad: 'alert-octagon', info: 'info', proposed: 's-proposed' };
const shown = computed(() => props.icon ?? (props.tone === undefined ? undefined : toneIcons[props.tone]));
</script>

<template>
    <span class="badge" :class="[tone && tone !== 'plain' ? `badge--${tone}` : tone === 'plain' ? 'badge--plain' : '', { 'badge--square': square }]">
        <Icon v-if="shown" :name="shown" /><slot />
    </span>
</template>
