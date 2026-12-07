import { type Ref, ref } from 'vue';

/** Column widths in px by stable column id, kept per table in localStorage under `imladris:cols:<key>`. */
export type Widths = Record<string, number>;

export const MIN_WIDTH = 48;
export const STEP = 16;
export const BIG_STEP = 64;
const PREFIX = 'imladris:cols:';

export function storageKey(key: string): string {
    return `${PREFIX}${key}`;
}

export function clampWidth(px: number): number {
    return Math.max(MIN_WIDTH, Math.round(px));
}

/** Saved widths; anything unreadable or out of range is dropped, never thrown. */
export function loadWidths(key: string): Widths {
    let raw: unknown;
    try {
        raw = JSON.parse(localStorage.getItem(storageKey(key)) ?? '{}');
    } catch {
        return {};
    }
    if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) {
        return {};
    }
    const out: Widths = {};
    for (const [id, px] of Object.entries(raw)) {
        if (typeof px === 'number' && Number.isFinite(px) && px >= MIN_WIDTH && px < 10_000) {
            out[id] = Math.round(px);
        }
    }
    return out;
}

export function saveWidths(key: string, widths: Widths): void {
    try {
        if (Object.keys(widths).length === 0) {
            localStorage.removeItem(storageKey(key));
        } else {
            localStorage.setItem(storageKey(key), JSON.stringify(widths));
        }
    } catch {
        // Storage full or blocked: widths just do not persist.
    }
}

/** The px change a key press asks for on a resize handle, or null for other keys. */
export function keyStep(event: Pick<KeyboardEvent, 'key' | 'shiftKey'>): number | null {
    const step = event.shiftKey ? BIG_STEP : STEP;
    if (event.key === 'ArrowLeft') return -step;
    if (event.key === 'ArrowRight') return step;
    return null;
}

/** `Probes in INC-0002` and `Probes in INC-0007` share widths: record codes become `*`. */
export function tableKey(page: string, caption: string): string {
    return `${page}:${caption.replace(/\b[A-Z]{2,4}-\d+\b/g, '*')}`;
}

export interface ColumnWidths {
    widths: Ref<Widths>;
    set: (id: string, px: number, persist?: boolean) => void;
    reset: (id: string) => void;
    resetAll: () => void;
    persist: () => void;
}

export function useColumnWidths(key: string): ColumnWidths {
    const widths = ref<Widths>(loadWidths(key));
    const persist = (): void => saveWidths(key, widths.value);
    return {
        widths,
        set(id, px, save = true) {
            widths.value = { ...widths.value, [id]: clampWidth(px) };
            if (save) persist();
        },
        reset(id) {
            const { [id]: _, ...rest } = widths.value;
            widths.value = rest;
            persist();
        },
        resetAll() {
            widths.value = {};
            persist();
        },
        persist,
    };
}

/** Follows the pointer from `pointerdown` on a handle until release; `onMove` gets the px moved. */
export function trackDrag(
    start: PointerEvent,
    onMove: (dx: number) => void,
    onEnd: () => void,
): void {
    start.preventDefault();
    const x0 = start.clientX;
    const move = (e: PointerEvent): void => onMove(e.clientX - x0);
    const up = (): void => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
        window.removeEventListener('pointercancel', up);
        document.body.classList.remove('is-col-resizing');
        onEnd();
    };
    document.body.classList.add('is-col-resizing');
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', up);
    window.addEventListener('pointercancel', up);
}
