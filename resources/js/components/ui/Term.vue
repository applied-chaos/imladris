<script setup lang="ts">
import { ref, useId } from 'vue';
import { useDismiss } from '@/lib/dismiss';
import { type GlossaryTerm, glossary } from '@/lib/glossary';

/** A glossary term in a heading or label; pressing it shows the GLOSSARY.md definition. */
const props = defineProps<{ term: GlossaryTerm }>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const id = useId();
useDismiss(root, open, () => trigger.value);

/** Inside a dialog, Escape closes only the definition. */
function onEscape(event: KeyboardEvent): void {
    if (open.value) {
        event.stopPropagation();
        open.value = false;
        trigger.value?.focus();
    }
}
</script>

<template>
    <span ref="root" class="term-wrap">
        <button ref="trigger" type="button" class="term" :aria-expanded="open" :aria-controls="id" :aria-describedby="open ? id : undefined" @click="open = !open" @keydown.esc="onEscape"><slot>{{ props.term }}</slot></button>
        <span v-if="open" :id="id" class="term-pop" role="note" :aria-label="`${props.term}, from the glossary`">
            <b>{{ props.term }}</b>
            {{ glossary[props.term] }}
        </span>
    </span>
</template>

<style scoped>
.term-wrap {
    position: relative;
    display: inline;
}
.term {
    padding: 0;
    border: 0;
    background: none;
    color: inherit;
    font: inherit;
    text-decoration: underline dotted;
    text-decoration-color: var(--line-strong);
    text-underline-offset: 3px;
    cursor: help;
}
.term:hover {
    text-decoration-color: currentColor;
}
.term-pop {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    z-index: 25;
    display: block;
    width: 320px;
    padding: 10px 12px;
    background: var(--panel);
    border: 1px solid var(--line);
    border-radius: var(--r);
    box-shadow: var(--shadow-pop);
    color: var(--text);
    font: 400 var(--t-sm) / 1.45 var(--font);
    text-align: left;
    text-transform: none;
    letter-spacing: normal;
    white-space: normal;
}
.term-pop b {
    display: block;
    margin-bottom: 2px;
    font-weight: 600;
}
</style>
