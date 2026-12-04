<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import Btn from './Btn.vue';

const props = defineProps<{ open: boolean; title: string; wide?: boolean; size?: 'sm' | 'md' | 'lg' }>();
const emit = defineEmits<{ close: [] }>();
const titleId = useId();
const root = ref<HTMLElement | null>(null);
let returnTo: HTMLElement | null = null;

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

function focusables(): HTMLElement[] {
    return Array.from(root.value?.querySelectorAll<HTMLElement>(FOCUSABLE) ?? []);
}

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.stopPropagation();
        emit('close');
        return;
    }
    if (event.key !== 'Tab') {
        return;
    }
    const items = focusables();
    const first = items[0];
    const last = items[items.length - 1];
    if (first === undefined || last === undefined) {
        return;
    }
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

watch(
    () => props.open,
    async (open) => {
        if (open) {
            returnTo = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            await nextTick();
            (root.value?.querySelector<HTMLElement>('[autofocus], input, select, textarea') ?? focusables()[0])?.focus();
        } else {
            returnTo?.focus();
            returnTo = null;
        }
    },
);
onBeforeUnmount(() => returnTo?.focus());
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="scrim">
            <div ref="root" class="dialog" :class="`dialog--${size ?? (wide ? 'lg' : 'md')}`" role="dialog" aria-modal="true" :aria-labelledby="titleId" @keydown="onKey">
                <div class="dialog-head">
                    <h2 :id="titleId">{{ title }}</h2>
                    <Btn variant="ghost" size="sm" icon="x" icon-only aria-label="Close" @click="emit('close')" />
                </div>
                <slot />
            </div>
        </div>
    </Teleport>
</template>
