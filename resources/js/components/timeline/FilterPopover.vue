<script setup lang="ts">
import { nextTick, ref } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import Icon from '@/components/ui/Icon.vue';
import { useDismiss } from '@/lib/dismiss';

/** A filter chip that opens a small form. `summary` is null while the filter is unset. */
const props = withDefaults(defineProps<{ label: string; summary: string | null; valid?: boolean }>(), { valid: true });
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

function submit(): void {
    if (!props.valid) {
        return;
    }
    emit('apply');
    open.value = false;
}

useDismiss(root, open, () => trigger.value);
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
                <Btn size="sm" variant="primary" type="submit" :disabled="!valid">Apply</Btn>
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
