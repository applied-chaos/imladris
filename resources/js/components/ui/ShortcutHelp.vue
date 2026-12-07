<script setup lang="ts">
import { computed } from 'vue';
import { globalShortcuts, pageKeys } from '@/lib/shortcuts';
import Dialog from './Dialog.vue';

/** The `?` cheat sheet: this page's shortcuts, then the ones every page has. */
defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();
const shortcuts = computed(() => [...(pageKeys.value?.shortcuts() ?? []), ...globalShortcuts]);
</script>

<template>
    <Dialog :open="open" title="Keyboard shortcuts" size="sm" @close="emit('close')">
        <div class="dialog-body">
            <dl class="dl dl--wide">
                <template v-for="s in shortcuts" :key="s.label">
                    <dt><template v-for="(k, i) in s.keys" :key="k"><template v-if="i > 0"> / </template><kbd>{{ k }}</kbd></template></dt>
                    <dd>{{ s.label }}</dd>
                </template>
            </dl>
            <p class="small muted">Shortcuts pause while you type in a field or a dialog is open.</p>
        </div>
    </Dialog>
</template>
