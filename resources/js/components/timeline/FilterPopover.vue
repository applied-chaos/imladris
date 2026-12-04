<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import Icon from '@/components/ui/Icon.vue';

/** A filter chip that opens a small form. `summary` is null while the filter is unset. */
defineProps<{ label: string; summary: string | null }>();
const emit = defineEmits<{ open: []; apply: []; clear: [] }>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);

async function toggle(): Promise<void> {
    open.value = !open.value;
    if (open.value) {
        emit('open');
        await nextTick();
        root.value?.querySelector<HTMLElement>('.pop input, .pop select')?.focus();
    }
}

function close(): void {
    open.value = false;
    trigger.value?.focus();
}

function submit(): void {
    emit('apply');
    open.value = false;
}

function away(event: MouseEvent): void {
    if (open.value && root.value !== null && event.target instanceof Node && !root.value.contains(event.target)) {
        open.value = false;
    }
}
function onEscape(event: KeyboardEvent): void {
    if (open.value && event.key === 'Escape') {
        event.stopPropagation();
        close();
    }
}
document.addEventListener('mousedown', away);
document.addEventListener('keydown', onEscape);
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', away);
    document.removeEventListener('keydown', onEscape);
});
</script>

<template>
    <div ref="root" class="chip-wrap">
        <span class="filter-chip" :class="{ 'is-set': summary !== null }">
            <button ref="trigger" type="button" class="chip-btn" aria-haspopup="dialog" :aria-expanded="open" @click="toggle">
                {{ summary === null ? label : `${label}: ${summary}` }}
                <Icon v-if="summary === null" name="chevron-down" size="sm" />
            </button>
            <button v-if="summary !== null" type="button" class="chip-btn" :aria-label="`Remove filter ${label}`" @click="emit('clear')"><Icon name="x" size="sm" /></button>
        </span>
        <form v-if="open" class="menu pop" role="dialog" :aria-label="`${label} filter`" @submit.prevent="submit">
            <div class="stack stack--sm"><slot /></div>
            <div class="row pop-foot">
                <Btn size="sm" variant="primary" type="submit">Apply</Btn>
                <Btn size="sm" @click="emit('clear'); open = false">Clear</Btn>
            </div>
        </form>
    </div>
</template>

<style scoped>
.chip-wrap { position: relative; display: inline-block; }
.chip-btn { display: inline-flex; align-items: center; gap: 6px; padding: 0; border: 0; background: none; color: inherit; font: inherit; cursor: pointer; }
.filter-chip { cursor: default; }
.pop { top: calc(100% + 4px); left: 0; width: 280px; padding: 12px; }
.pop-foot { margin-top: 12px; justify-content: flex-end; }
</style>
