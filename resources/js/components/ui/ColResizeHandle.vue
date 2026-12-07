<script setup lang="ts">
import { keyStep, MIN_WIDTH } from '@/lib/columnWidths';

/** The grip on a column's right edge: drag, arrow keys (16px, Shift 64px), double-click to reset. */
defineProps<{ label: string; width: number }>();
const emit = defineEmits<{ grab: [event: PointerEvent]; step: [px: number]; reset: [] }>();

function onKey(event: KeyboardEvent): void {
    const step = keyStep(event);
    if (step !== null) {
        event.preventDefault();
        emit('step', step);
    }
}
</script>

<template>
    <!-- biome-ignore lint/a11y/useSemanticElements: a focusable window splitter; <hr> cannot hold the value and handlers -->
    <span class="col-grip" role="separator" aria-orientation="vertical" tabindex="0" :aria-label="`Resize ${label}`" :aria-valuenow="Math.round(width)" :aria-valuemin="MIN_WIDTH" :title="`Drag to resize ${label}; double-click to reset`" @pointerdown="emit('grab', $event)" @keydown="onKey" @dblclick="emit('reset')"></span>
</template>
