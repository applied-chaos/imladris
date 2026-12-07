<script setup lang="ts">
import Btn from './Btn.vue';
import Dialog from './Dialog.vue';
import type { IconId } from './icons';

/** A yes/no step before an action that is hard to undo (Remove member, Revoke token). */
withDefaults(defineProps<{ open: boolean; title: string; confirm: string; busy?: boolean; icon?: IconId }>(), { icon: 'trash' });
const emit = defineEmits<{ confirm: []; close: [] }>();
</script>

<template>
    <Dialog :open="open" :title="title" @close="emit('close')">
        <div class="dialog-body"><slot /></div>
        <div class="dialog-foot">
            <Btn @click="emit('close')">Cancel</Btn>
            <Btn variant="danger" :icon="icon" :disabled="busy" @click="emit('confirm')">{{ confirm }}</Btn>
        </div>
    </Dialog>
</template>
