<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import Icon from './Icon.vue';

export interface ComboOption {
    value: string;
    label?: string | undefined;
}

const props = defineProps<{
    id: string;
    modelValue: string;
    options: readonly ComboOption[];
    label: string;
    describedBy?: string | undefined;
    invalid?: boolean | undefined;
    placeholder?: string | undefined;
    optional?: boolean | undefined;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; search: [text: string] }>();

const listId = useId();
const open = ref(false);
const active = ref(-1);
const optionId = (i: number) => `${listId}-${i}`;
const expanded = computed(() => open.value && props.options.length > 0);

function type(event: Event): void {
    const text = (event.target as HTMLInputElement).value;
    emit('update:modelValue', text);
    emit('search', text);
    open.value = true;
    active.value = -1;
}

function choose(option: ComboOption): void {
    emit('update:modelValue', option.value);
    open.value = false;
    active.value = -1;
}

function show(): void {
    open.value = true;
    emit('search', props.modelValue);
}

function move(step: 1 | -1): void {
    if (!open.value) {
        show();
        return;
    }
    const count = props.options.length;
    if (count > 0) {
        active.value = (active.value + step + count) % count;
    }
}

function enter(event: KeyboardEvent): void {
    const option = props.options[active.value];
    if (expanded.value && option !== undefined) {
        event.preventDefault();
        choose(option);
    }
}

function dismiss(event: KeyboardEvent): void {
    if (expanded.value) {
        event.stopPropagation();
        open.value = false;
        active.value = -1;
    }
}
</script>

<template>
    <div class="combo">
        <input
            :id="id"
            class="input combo-input"
            type="text"
            role="combobox"
            autocomplete="off"
            :required="!optional"
            aria-autocomplete="list"
            :aria-label="label"
            :aria-expanded="expanded"
            :aria-controls="listId"
            :aria-activedescendant="expanded && active >= 0 ? optionId(active) : undefined"
            :aria-describedby="describedBy"
            :aria-invalid="invalid"
            :placeholder="placeholder"
            :value="modelValue"
            @input="type"
            @focus="show"
            @click="show"
            @blur="open = false"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter="enter"
            @keydown.esc="dismiss"
        />
        <Icon name="chevron-down" class="combo-chevron" />
        <div v-show="expanded" :id="listId" class="menu combo-list" role="listbox" :aria-label="label">
            <div v-for="(option, i) in options" :id="optionId(i)" :key="option.value" role="option" tabindex="-1" :aria-selected="i === active" class="combo-option" :class="{ 'is-active': i === active }" @mousedown.prevent="choose(option)">
                <span>{{ option.value }}</span><span v-if="option.label && option.label !== option.value" class="muted small">{{ option.label }}</span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.combo { position: relative; }
.combo-input { padding-right: 32px; }
.combo-chevron { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: var(--text-3); pointer-events: none; }
.combo-list { top: calc(100% + 4px); left: 0; right: 0; margin: 0; max-height: 240px; overflow: auto; }
.combo-option { display: flex; justify-content: space-between; gap: 12px; padding: 7px 10px; border-radius: 4px; cursor: pointer; }
.combo-option.is-active, .combo-option:hover { background: var(--accent-soft); }
</style>
