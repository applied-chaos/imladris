<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import {
    type Crop,
    initialCrop,
    MAX_ZOOM,
    MIN_ZOOM,
    rotatedSize,
    sourceSquare,
    withPan,
    withZoom,
} from '@/lib/crop';

/** Drag to move, wheel or slider to zoom, rotate in quarter turns. Emits a 512 px square PNG; the server re-encodes it. */
const props = defineProps<{ file: File }>();
const emit = defineEmits<{ cropped: [blob: Blob]; cancel: [] }>();

const VIEW = 240;
const RESOLUTION = 2;
const OUTPUT = 512;

const canvas = ref<HTMLCanvasElement | null>(null);
const crop = ref<Crop>(initialCrop());
const turns = ref(0);
const source = shallowRef<ImageBitmap | null>(null);
const upright = shallowRef<HTMLCanvasElement | null>(null);
const failed = ref(false);
let drag: { x: number; y: number } | null = null;

const size = computed(() => ({ width: upright.value?.width ?? 1, height: upright.value?.height ?? 1 }));

function turn(bitmap: ImageBitmap, quarterTurns: number): HTMLCanvasElement {
    const { width, height } = rotatedSize({ width: bitmap.width, height: bitmap.height }, quarterTurns);
    const out = document.createElement('canvas');
    out.width = width;
    out.height = height;
    const ctx = out.getContext('2d');
    if (ctx !== null) {
        ctx.translate(width / 2, height / 2);
        ctx.rotate((quarterTurns * Math.PI) / 2);
        ctx.drawImage(bitmap, -bitmap.width / 2, -bitmap.height / 2);
    }
    return out;
}

function paint(target: HTMLCanvasElement, pixels: number): void {
    const picture = upright.value;
    const ctx = target.getContext('2d');
    if (picture === null || ctx === null) {
        return;
    }
    const square = sourceSquare(crop.value, size.value, VIEW);
    ctx.clearRect(0, 0, pixels, pixels);
    ctx.drawImage(picture, square.x, square.y, square.side, square.side, 0, 0, pixels, pixels);
}

function redraw(): void {
    if (canvas.value !== null) {
        paint(canvas.value, VIEW * RESOLUTION);
    }
}

async function load(): Promise<void> {
    failed.value = false;
    try {
        source.value = await createImageBitmap(props.file);
        turns.value = 0;
        upright.value = turn(source.value, 0);
        crop.value = initialCrop();
        redraw();
    } catch {
        failed.value = true;
    }
}

function rotate(): void {
    if (source.value === null) {
        return;
    }
    turns.value = (turns.value + 1) % 4;
    upright.value = turn(source.value, turns.value);
    crop.value = initialCrop();
    redraw();
}

function setZoom(zoom: number): void {
    crop.value = withZoom(crop.value, zoom, size.value, VIEW);
    redraw();
}

function nudge(dx: number, dy: number): void {
    crop.value = withPan(crop.value, dx, dy, size.value, VIEW);
    redraw();
}

function onDown(event: PointerEvent): void {
    drag = { x: event.clientX, y: event.clientY };
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
}

function onMove(event: PointerEvent): void {
    if (drag === null) {
        return;
    }
    nudge(event.clientX - drag.x, event.clientY - drag.y);
    drag = { x: event.clientX, y: event.clientY };
}

function onUp(): void {
    drag = null;
}

function onWheel(event: WheelEvent): void {
    event.preventDefault();
    setZoom(crop.value.zoom * (event.deltaY < 0 ? 1.08 : 1 / 1.08));
}

function onKey(event: KeyboardEvent): void {
    const step = event.shiftKey ? 30 : 10;
    const moves: Record<string, [number, number]> = {
        ArrowLeft: [step, 0],
        ArrowRight: [-step, 0],
        ArrowUp: [0, step],
        ArrowDown: [0, -step],
    };
    const move = moves[event.key];
    if (move !== undefined) {
        event.preventDefault();
        nudge(move[0], move[1]);
    } else if (event.key === '+' || event.key === '=') {
        event.preventDefault();
        setZoom(crop.value.zoom * 1.1);
    } else if (event.key === '-') {
        event.preventDefault();
        setZoom(crop.value.zoom / 1.1);
    }
}

function confirm(): void {
    const out = document.createElement('canvas');
    out.width = OUTPUT;
    out.height = OUTPUT;
    paint(out, OUTPUT);
    out.toBlob((blob) => {
        if (blob !== null) {
            emit('cropped', blob);
        }
    }, 'image/png');
}

onMounted(load);
watch(() => props.file, load);
onBeforeUnmount(() => source.value?.close());
</script>

<template>
    <div class="cropper">
        <p v-if="failed" class="error-text" role="alert">That file could not be opened as an image.</p>
        <template v-else>
            <canvas
                ref="canvas"
                class="cropper-view"
                :width="VIEW * RESOLUTION"
                :height="VIEW * RESOLUTION"
                tabindex="0"
                role="img"
                aria-label="Crop preview. Drag or use the arrow keys to move the picture, plus and minus to zoom."
                @pointerdown="onDown"
                @pointermove="onMove"
                @pointerup="onUp"
                @pointercancel="onUp"
                @wheel="onWheel"
                @keydown="onKey"
            />
            <div class="cropper-controls">
                <label class="cropper-zoom">
                    <span class="label">Zoom</span>
                    <input type="range" :min="MIN_ZOOM" :max="MAX_ZOOM" step="0.01" :value="crop.zoom" @input="setZoom(Number(($event.target as HTMLInputElement).value))" />
                </label>
                <Btn size="sm" icon="refresh" @click="rotate">Rotate</Btn>
            </div>
        </template>
        <div class="cropper-actions">
            <Btn variant="primary" :disabled="failed || upright === null" @click="confirm">Use this crop</Btn>
            <Btn @click="emit('cancel')">Cancel</Btn>
        </div>
    </div>
</template>
