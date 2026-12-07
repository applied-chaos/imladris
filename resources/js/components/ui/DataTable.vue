<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, onUpdated, ref, watch } from 'vue';
import { tableKey, trackDrag, useColumnWidths } from '@/lib/columnWidths';
import ColResizeHandle from './ColResizeHandle.vue';

/**
 * A table in the mockup's wrapper: `head` is the `<tr>` of headers, the default slot the body rows, `foot` the caption line.
 * Every header but checkboxes and empty ones can be resized; widths persist per `storageKey` (default: page and caption).
 */
const props = defineProps<{ caption: string; storageKey?: string }>();

function pageName(): string {
    try {
        return usePage().component;
    } catch {
        return window.location.pathname;
    }
}
const columns = useColumnWidths(props.storageKey ?? tableKey(pageName(), props.caption));

interface Col {
    id: string;
    label: string;
    resizable: boolean;
    shown: boolean;
    natural: number;
    right: number;
}
const table = ref<HTMLTableElement | null>(null);
const cols = ref<Col[]>([]);
const headHeight = ref(0);
const fixed = ref(false);
let signature = '';

const headerCells = (): HTMLTableCellElement[] => {
    const rows = table.value?.tHead?.rows;
    return rows === undefined || rows.length === 0 ? [] : Array.from(rows[rows.length - 1]?.cells ?? []);
};
const idOf = (th: HTMLElement): string => th.dataset.col ?? (th.textContent ?? '').replace(/\s+/g, ' ').trim();
const widthOf = (c: Col): number => columns.widths.value[c.id] ?? c.natural;
const customised = computed(() => cols.value.some((c) => columns.widths.value[c.id] !== undefined));

function read(withNatural: boolean): void {
    const next = headerCells().map((th, i) => {
        const id = idOf(th);
        return {
            id,
            label: id,
            resizable: id !== '' && !th.classList.contains('check') && !th.hasAttribute('data-no-resize'),
            shown: getComputedStyle(th).display !== 'none',
            natural: withNatural ? th.getBoundingClientRect().width : (cols.value[i]?.natural ?? th.getBoundingClientRect().width),
            right: th.offsetLeft + th.offsetWidth,
        };
    });
    if (JSON.stringify(next) !== JSON.stringify(cols.value)) {
        cols.value = next;
    }
    const height = table.value?.tHead?.offsetHeight ?? 0;
    if (height !== headHeight.value) {
        headHeight.value = height;
    }
}

/** Measures natural widths in auto layout, then fixes the layout when any width is saved. */
async function remeasure(): Promise<void> {
    fixed.value = false;
    await nextTick();
    read(true);
    fixed.value = customised.value;
    await nextTick();
    read(false);
}

function freeze(): void {
    if (!fixed.value) {
        read(true);
        fixed.value = true;
    }
}

function grab(c: Col, event: PointerEvent): void {
    freeze();
    const start = widthOf(c);
    trackDrag(event, (dx) => columns.set(c.id, start + dx, false), () => columns.persist());
}
function step(c: Col, px: number): void {
    freeze();
    columns.set(c.id, widthOf(c) + px);
}
function reset(c: Col): void {
    columns.reset(c.id);
    if (!customised.value) {
        void remeasure();
    }
}
function resetAll(): void {
    columns.resetAll();
    void remeasure();
}
defineExpose({ resetAll, customised });

watch(columns.widths, async () => {
    await nextTick();
    read(false);
});

let observer: ResizeObserver | undefined;
onMounted(() => {
    signature = headerCells().map(idOf).join('|');
    void remeasure();
    if (typeof ResizeObserver !== 'undefined' && table.value !== null) {
        observer = new ResizeObserver(() => read(false));
        observer.observe(table.value);
    }
});
onUpdated(() => {
    const now = headerCells().map(idOf).join('|');
    if (now !== signature) {
        signature = now;
        void remeasure();
    } else {
        read(false);
    }
});
onBeforeUnmount(() => observer?.disconnect());

const tableStyle = computed(() => (fixed.value ? { tableLayout: 'fixed' as const, width: `${cols.value.reduce((sum, c) => sum + widthOf(c), 0)}px`, minWidth: '100%' } : undefined));
</script>

<template>
    <div class="table-wrap">
        <table ref="table" class="table" :class="{ 'is-fixed': fixed }" :style="tableStyle">
            <caption class="sr">{{ caption }}</caption>
            <colgroup v-if="fixed"><col v-for="c in cols" :key="c.id" :style="{ width: `${widthOf(c)}px` }" /></colgroup>
            <thead><slot name="head" /></thead>
            <tbody><slot /></tbody>
        </table>
        <div class="col-grips" :style="{ height: `${headHeight}px` }">
            <template v-for="c in cols" :key="c.id">
                <ColResizeHandle v-if="c.resizable && c.shown" :label="c.label" :width="widthOf(c)" :style="{ left: `${c.right}px` }" @grab="grab(c, $event)" @step="step(c, $event)" @reset="reset(c)" />
            </template>
        </div>
        <div v-if="$slots.foot || customised" class="table-foot">
            <slot name="foot" />
            <button v-if="customised" type="button" class="reset-widths" @click="resetAll">Reset column widths</button>
        </div>
    </div>
</template>

<style scoped>
.col-grips { position: absolute; top: 0; left: 0; width: 0; pointer-events: none; }
.col-grips :deep(.col-grip) { pointer-events: auto; }
.table-foot { flex-wrap: wrap; }
.is-fixed :deep(th) { overflow: hidden; text-overflow: ellipsis; }
.is-fixed :deep(td) { overflow-wrap: anywhere; }
.reset-widths { margin-left: auto; padding: 0; border: 0; background: none; color: var(--text-3); font: inherit; text-decoration: underline; text-underline-offset: 2px; cursor: pointer; }
.reset-widths:hover, .reset-widths:focus-visible { color: var(--accent-text); }
</style>
