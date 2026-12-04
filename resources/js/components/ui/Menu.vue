<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';

export interface MenuItem {
    label: string;
    href?: string;
    onSelect?: () => void;
}

defineProps<{ items: MenuItem[]; label: string }>();
const open = ref(false);
const root = ref<HTMLElement | null>(null);

function away(event: MouseEvent): void {
    if (root.value !== null && event.target instanceof Node && !root.value.contains(event.target)) {
        open.value = false;
    }
}
document.addEventListener('mousedown', away);
onBeforeUnmount(() => document.removeEventListener('mousedown', away));
</script>

<template>
    <div ref="root" style="position: relative; display: inline-block">
        <button class="btn" type="button" aria-haspopup="menu" :aria-expanded="open" @click="open = !open" @keydown.esc="open = false"><slot name="trigger">{{ label }}</slot></button>
        <div v-if="open" class="menu" role="menu" tabindex="-1" @keydown.esc="open = false">
            <template v-for="item in items" :key="item.label">
                <a v-if="item.href" role="menuitem" :href="item.href">{{ item.label }}</a>
                <button v-else type="button" role="menuitem" @click="item.onSelect?.(); open = false">{{ item.label }}</button>
            </template>
        </div>
    </div>
</template>
