<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { useDismiss } from '@/lib/dismiss';

export interface MenuItem {
    label: string;
    href?: string;
    onSelect?: () => void;
    current?: boolean;
}

/** `triggerClass` replaces the default button look (the top bar's user menu is not a `.btn`); `header` is static text above the items. */
const props = defineProps<{ items: MenuItem[]; label: string; triggerClass?: string; align?: 'end' }>();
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
        <button ref="trigger" :class="props.triggerClass ?? 'btn'" type="button" aria-haspopup="menu" :aria-expanded="open" :aria-label="props.triggerClass ? props.label : undefined" @click="toggle"><slot name="trigger">{{ props.label }}</slot></button>
        <div v-if="open" ref="list" class="menu" :class="{ 'menu--end': props.align === 'end' }" role="menu" :aria-label="props.label" @keydown="onKey">
            <div v-if="$slots.header" class="menu-head"><slot name="header" /></div>
            <template v-for="item in props.items" :key="item.label">
                <Link v-if="item.href" role="menuitem" :href="item.href" :aria-current="item.current ? 'page' : undefined" @click="open = false">{{ item.label }}</Link>
                <button v-else type="button" role="menuitem" @click="item.onSelect?.(); open = false">{{ item.label }}</button>
            </template>
        </div>
    </div>
</template>
