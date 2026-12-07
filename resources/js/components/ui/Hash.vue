<script setup lang="ts">
import { computed, ref } from 'vue';
import Icon from './Icon.vue';

/** A shortened hash; `copy` shows eight characters and a button that copies the whole value. */
const props = defineProps<{ value: string; length?: number; copy?: boolean }>();
const shown = computed(() => props.value.slice(0, props.length ?? (props.copy ? 8 : 12)));
const copied = ref(false);

async function copyValue(): Promise<void> {
    await navigator.clipboard.writeText(props.value);
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 2000);
}
</script>

<template>
    <span v-if="copy" class="hash-copy nowrap">
        <span class="hash mono" :title="value">{{ shown }}</span>
        <button type="button" class="hash-copy-btn" :aria-label="copied ? 'Copied' : `Copy SHA-256 ${value}`" :title="copied ? 'Copied' : 'Copy'" @click="copyValue"><Icon :name="copied ? 'check' : 'copy'" size="sm" /></button>
    </span>
    <span v-else class="hash mono" :title="value">{{ shown }}</span>
</template>

<style scoped>
.hash-copy { display: inline-flex; align-items: center; gap: 4px; }
.hash-copy-btn { display: inline-flex; padding: 2px; border: 0; border-radius: var(--r-sm); background: none; color: var(--text-3); cursor: pointer; }
.hash-copy-btn:hover { color: var(--text); background: var(--panel-2); }
</style>
