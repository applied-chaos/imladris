<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useShared } from '@/lib/shared';
import { pageTitle } from '@/lib/title';
import Icon from './Icon.vue';

export interface Crumb {
    label: string;
    href?: string;
}

/** `heading` is `h2` for a header inside a page that already has its h1. */
const props = withDefaults(defineProps<{ crumbs?: Crumb[]; title?: string; code?: string; heading?: 'h1' | 'h2'; clamp?: boolean }>(), { heading: 'h1' });

const page = useShared();
const documentTitle = computed(() => pageTitle({ code: props.code, title: props.title, incident: page.props.incident?.incident.code }));
</script>

<template>
    <Head v-if="heading === 'h1'" :title="documentTitle" />
    <nav v-if="crumbs && crumbs.length > 0" class="crumbs" aria-label="Breadcrumb">
        <template v-for="(crumb, index) in crumbs" :key="crumb.label">
            <Icon v-if="index > 0" name="chevron-right" size="sm" />
            <Link v-if="crumb.href !== undefined" :href="crumb.href">{{ crumb.label }}</Link>
            <span v-else aria-current="page">{{ crumb.label }}</span>
        </template>
    </nav>
    <div class="page-head">
        <div class="title">
            <component :is="heading" :class="{ 'title--clamp': clamp }" :title="clamp ? title : undefined"><span v-if="code" class="code">{{ code }}</span>{{ title }}<slot name="title" /></component>
            <div v-if="$slots.meta" class="page-meta"><slot name="meta" /></div>
        </div>
        <div v-if="$slots.actions" class="actions"><slot name="actions" /></div>
    </div>
</template>

<style scoped>
.title--clamp { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; }
</style>
