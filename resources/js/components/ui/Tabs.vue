<script setup lang="ts">
import { nextTick, useId } from 'vue';

export interface TabItem {
    id: string;
    label: string;
}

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
    <div class="tabs" role="tablist" :aria-label="label">
        <button
            v-for="(tab, index) in tabs"
            :id="`${base}-${tab.id}`"
            :key="tab.id"
            type="button"
            role="tab"
            :aria-selected="model === tab.id"
            :aria-controls="$slots.default ? `${base}-panel` : undefined"
            :tabindex="model === tab.id ? 0 : -1"
            @click="model = tab.id"
            @keydown="onKey($event, index)"
        >{{ tab.label }}</button>
    </div>
    <div v-if="$slots.default" :id="`${base}-panel`" role="tabpanel" :aria-labelledby="`${base}-${model}`"><slot /></div>
</template>
