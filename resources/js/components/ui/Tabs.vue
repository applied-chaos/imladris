<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { nextTick, useId } from 'vue';

export interface TabItem {
    id: string;
    label: string;
    /** Renders the tab as a link to its own page. */
    href?: string;
}

// Two roots (list and panel): attributes go on the list.
defineOptions({ inheritAttrs: false });
const model = defineModel<string>({ required: true });
const props = defineProps<{ tabs: TabItem[]; label: string }>();
const base = useId();

async function onKey(event: KeyboardEvent, index: number): Promise<void> {
    const last = props.tabs.length - 1;
    const target = { ArrowRight: index === last ? 0 : index + 1, ArrowLeft: index === 0 ? last : index - 1, Home: 0, End: last }[event.key];
    const next = target === undefined ? undefined : props.tabs[target];
    if (next === undefined) {
        return;
    }
    event.preventDefault();
    model.value = next.id;
    await nextTick();
    document.getElementById(`${base}-${next.id}`)?.focus();
}
</script>

<template>
    <div v-bind="$attrs" class="tabs" :role="tabs.some((tab) => tab.href !== undefined) ? undefined : 'tablist'" :aria-label="label">
        <template v-for="(tab, index) in tabs" :key="tab.id">
        <Link
            v-if="tab.href !== undefined"
            :href="tab.href"
            :aria-current="model === tab.id ? 'page' : undefined"
        >{{ tab.label }}</Link>
        <button
            v-else
            :id="`${base}-${tab.id}`"
            type="button"
            role="tab"
            :aria-selected="model === tab.id"
            :aria-controls="$slots.default ? `${base}-panel` : undefined"
            :tabindex="model === tab.id ? 0 : -1"
            @click="model = tab.id"
            @keydown="onKey($event, index)"
        >{{ tab.label }}</button>
        </template>
    </div>
    <div v-if="$slots.default" :id="`${base}-panel`" role="tabpanel" :aria-labelledby="`${base}-${model}`"><slot /></div>
</template>
