<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { useDismiss } from '@/lib/dismiss';

export interface MenuItem {
    label: string;
    href?: string;
    onSelect?: () => void;
}

defineProps<{ items: MenuItem[]; label: string }>();
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const list = ref<HTMLElement | null>(null);
useDismiss(root, open, () => trigger.value);

function entries(): HTMLElement[] {
    return Array.from(list.value?.querySelectorAll<HTMLElement>('[role="menuitem"]') ?? []);
}

async function toggle(): Promise<void> {
    open.value = !open.value;
    if (open.value) {
        await nextTick();
        entries()[0]?.focus();
    }
}

function onKey(event: KeyboardEvent): void {
    const items = entries();
    const at = items.indexOf(document.activeElement as HTMLElement);
    const step = event.key === 'ArrowDown' ? 1 : event.key === 'ArrowUp' ? -1 : 0;
    if (step !== 0) {
        event.preventDefault();
        items[(at + step + items.length) % items.length]?.focus();
    } else if (event.key === 'Home') {
        event.preventDefault();
        items[0]?.focus();
    } else if (event.key === 'End') {
        event.preventDefault();
        items.at(-1)?.focus();
    }
}
</script>

<template>
    <div ref="root" class="menu-wrap">
        <button ref="trigger" class="btn" type="button" aria-haspopup="menu" :aria-expanded="open" @click="toggle"><slot name="trigger">{{ label }}</slot></button>
        <div v-if="open" ref="list" class="menu" role="menu" :aria-label="label" @keydown="onKey">
            <template v-for="item in items" :key="item.label">
                <Link v-if="item.href" role="menuitem" :href="item.href" @click="open = false">{{ item.label }}</Link>
                <button v-else type="button" role="menuitem" @click="item.onSelect?.(); open = false">{{ item.label }}</button>
            </template>
        </div>
    </div>
</template>
