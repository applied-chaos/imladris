<script setup lang="ts">
import PageHeader from './PageHeader.vue';

/**
 * The record-view template: breadcrumb back to the list, header with actions top right, then content beside a Details aside.
 * `section` is the list's name (plural), `noun` the singular used to label the aside.
 */
const props = defineProps<{ section: string; list: string; code: string; title: string; noun?: string; clampTitle?: boolean }>();
const noun = props.noun ?? props.section.replace(/s$/, '');
</script>

<template>
    <div class="record-view">
        <PageHeader :crumbs="[{ label: section, href: list }, { label: code }]" :code="code" :title="title" :clamp="clampTitle">
            <template v-if="$slots.meta" #meta><slot name="meta" /></template>
            <template v-if="$slots.actions" #actions><slot name="actions" /></template>
        </PageHeader>
        <div class="main--split">
            <div><slot /></div>
            <aside class="aside" :aria-label="`${noun} details`"><slot name="aside" /></aside>
        </div>
    </div>
</template>
