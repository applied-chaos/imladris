<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import type { IconId } from './icons';

withDefaults(
    defineProps<{
        variant?: 'primary' | 'ghost' | 'danger' | 'danger-outline';
        size?: 'sm';
        icon?: IconId | undefined;
        iconOnly?: boolean;
        href?: string | undefined;
        /** Plain anchor for API routes and downloads, not an Inertia visit. */
        download?: boolean;
        type?: 'button' | 'submit';
        disabled?: boolean;
        form?: string;
    }>(),
    { type: 'button' },
);
</script>

<template>
    <a v-if="href !== undefined && download" class="btn" :class="[variant && `btn--${variant}`, size && `btn--${size}`, { 'btn--icon': iconOnly }]" :href="href" download>
        <Icon v-if="icon" :name="icon" /><slot />
    </a>
    <Link v-else-if="href !== undefined" class="btn" :class="[variant && `btn--${variant}`, size && `btn--${size}`, { 'btn--icon': iconOnly }]" :href="href">
        <Icon v-if="icon" :name="icon" /><slot />
    </Link>
    <button v-else class="btn" :class="[variant && `btn--${variant}`, size && `btn--${size}`, { 'btn--icon': iconOnly }]" :type="type" :disabled="disabled" :form="form">
        <Icon v-if="icon" :name="icon" /><slot />
    </button>
</template>
