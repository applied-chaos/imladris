<script setup lang="ts">
import Icon from './Icon.vue';
import type { IconId } from './icons';

const icons = { ok: 'check', warn: 'alert', bad: 's-refuted', info: 'info', accent: 'key' } as const satisfies Record<string, IconId>;

withDefaults(defineProps<{ tone?: keyof typeof icons; icon?: IconId; role?: 'alert' | 'status' | 'note' }>(), { tone: 'info', role: 'note' });
</script>

<template>
    <div class="alert" :class="`alert--${tone}`" :role="role">
        <Icon :name="icon ?? icons[tone]" />
        <div class="grow"><slot /></div>
        <slot name="action" />
    </div>
</template>
