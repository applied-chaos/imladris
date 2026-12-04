<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';

export interface ChipOption {
    value: string;
    label: string;
}

/** A filter chip that opens a small radio menu; `any` is the empty value. */
const model = defineModel<string>({ required: true });
const props = defineProps<{ label: string; options: ChipOption[]; anyLabel?: string }>();
const open = ref(false);
const root = ref<HTMLElement | null>(null);

function away(event: MouseEvent): void {
    if (root.value !== null && event.target instanceof Node && !root.value.contains(event.target)) {
        open.value = false;
    }
}
document.addEventListener('mousedown', away);
onBeforeUnmount(() => document.removeEventListener('mousedown', away));

function choose(value: string): void {
    model.value = value;
    open.value = false;
}

function current(): string {
    return props.options.find((o) => o.value === model.value)?.label ?? props.anyLabel ?? 'any';
}
</script>

<template>
    <div ref="root" style="position: relative; display: inline-block">
        <button class="filter-chip" :class="{ 'is-set': model !== '' }" type="button" aria-haspopup="menu" :aria-expanded="open" @click="open = !open" @keydown.esc="open = false">
            {{ label }}: {{ current() }} <Icon name="chevron-down" size="sm" />
        </button>
        <div v-if="open" class="menu" role="menu" tabindex="-1" :aria-label="label" @keydown.esc="open = false">
            <button type="button" role="menuitemradio" :aria-checked="model === ''" @click="choose('')">{{ anyLabel ?? 'any' }}</button>
            <button v-for="option in options" :key="option.value" type="button" role="menuitemradio" :aria-checked="model === option.value" @click="choose(option.value)">{{ option.label }}</button>
        </div>
    </div>
</template>
