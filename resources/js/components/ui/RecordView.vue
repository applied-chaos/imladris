<script setup lang="ts">
import { computed } from 'vue';
import PageHeader from './PageHeader.vue';

/**
 * The record-view template: breadcrumb back to the list, header with actions top right, then content beside a Details aside.
 * `section` is the list's name (plural), `noun` the singular used to label the aside; `incident` (a reference) puts the
 * Incident ahead of the list in the breadcrumb.
 */
const props = defineProps<{ section: string; list: string; code: string; title: string; noun?: string; clampTitle?: boolean; incident?: string }>();
const noun = props.noun ?? props.section.replace(/s$/, '');
const crumbs = computed(() => [
    ...(props.incident === undefined ? [] : [{ label: 'Incidents', href: '/incidents' }, { label: props.incident, href: `/incidents/${props.incident}` }]),
    { label: props.section, href: props.list },
    { label: props.code },
]);
</script>

<template>
    <div class="record-view">
        <PageHeader :crumbs="crumbs" :code="code" :title="title" :clamp="clampTitle">
            <template v-if="$slots.meta" #meta><slot name="meta" /></template>
            <template v-if="$slots.actions" #actions><slot name="actions" /></template>
        </PageHeader>
        <div class="main--split">
            <div><slot /></div>
            <aside class="aside" :aria-label="`${noun} details`"><slot name="aside" /></aside>
        </div>
    </div>
</template>
