<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';

export interface Crumb {
    label: string;
    href?: string;
}

/** `heading` is `h2` for a header inside a page that already has its h1. */
withDefaults(defineProps<{ crumbs?: Crumb[]; title?: string; code?: string; heading?: 'h1' | 'h2' }>(), { heading: 'h1' });
</script>

<template>
    <nav v-if="crumbs && crumbs.length > 0" class="crumbs" aria-label="Breadcrumb">
        <template v-for="(crumb, index) in crumbs" :key="crumb.label">
            <Icon v-if="index > 0" name="chevron-right" size="sm" />
            <Link v-if="crumb.href !== undefined" :href="crumb.href">{{ crumb.label }}</Link>
            <span v-else aria-current="page">{{ crumb.label }}</span>
        </template>
    </nav>
    <div class="page-head">
        <div class="title">
            <component :is="heading"><span v-if="code" class="code">{{ code }}</span>{{ title }}<slot name="title" /></component>
            <div v-if="$slots.meta" class="page-meta"><slot name="meta" /></div>
        </div>
        <div v-if="$slots.actions" class="actions"><slot name="actions" /></div>
    </div>
</template>
