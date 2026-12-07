import { onBeforeUnmount, onMounted, type Ref, ref, shallowRef, useTemplateRef } from 'vue';

export interface Shortcut {
    keys: string[];
    label: string;
}

export interface PageKeys {
    shortcuts: () => Shortcut[];
    /** False when the page has no filter to focus. */
    focusFilter?: () => boolean;
}

export const globalShortcuts: Shortcut[] = [
    { keys: ['/'], label: 'Focus the filter, or search where the page has none' },
    { keys: ['?'], label: 'Show these shortcuts' },
];

/** What the current page adds to the cheat sheet, and where `/` goes. */
export const pageKeys = shallowRef<PageKeys | null>(null);

export function typing(target: EventTarget | null): boolean {
    return (
        target instanceof HTMLElement &&
        (target.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) ||
            target.closest('[contenteditable=""], [contenteditable="true"]') !== null)
    );
}

/** True when a shortcut must not fire: typing, a modifier held, or a modal dialog open. */
export function ignored(event: KeyboardEvent): boolean {
    return (
        event.ctrlKey ||
        event.metaKey ||
        event.altKey ||
        typing(event.target) ||
        document.querySelector('[role="dialog"][aria-modal="true"]') !== null
    );
}

/** Puts the page's shortcuts on the cheat sheet while it is mounted. */
export function usePageKeys(keys: PageKeys): void {
    onMounted(() => {
        pageKeys.value = keys;
    });
    onBeforeUnmount(() => {
        if (pageKeys.value === keys) {
            pageKeys.value = null;
        }
    });
}

export interface RowKey {
    key: string;
    label: string;
    when?: () => boolean;
    run: (code: string) => void;
}

export interface ListShortcutOptions {
    /** Defaults to following the row's first link. */
    open?: (code: string) => void;
    openLabel?: string;
    /** Whether rows carry selection checkboxes; `x` clicks the active row's. */
    select?: () => boolean;
    keys?: RowKey[];
}

/**
 * j/k move an active row over every `[data-row]` element (bind `row(code)` on each), Enter opens it,
 * x toggles its checkbox; `/` focuses the component's `ref="filterBar"`.
 */
export function useListShortcuts(options: ListShortcutOptions = {}): {
    active: Ref<string | null>;
    row: (code: string) => Record<string, unknown>;
} {
    const active = ref<string | null>(null);
    const filterBar = useTemplateRef<{ focus: () => void }>('filterBar');
    const extra = options.keys ?? [];

    function rows(): HTMLElement[] {
        return Array.from(document.querySelectorAll<HTMLElement>('[data-row]'));
    }

    function move(step: number): void {
        const list = rows();
        const at = list.findIndex((r) => r.dataset.row === active.value);
        const next =
            list[
                at < 0
                    ? step > 0
                        ? 0
                        : list.length - 1
                    : Math.min(Math.max(at + step, 0), list.length - 1)
            ];
        if (next !== undefined) {
            active.value = next.dataset.row ?? null;
            next.scrollIntoView?.({ block: 'nearest' });
        }
    }

    function onKey(event: KeyboardEvent): void {
        if (event.defaultPrevented || ignored(event)) {
            return;
        }
        if (event.key === 'j' || event.key === 'k') {
            event.preventDefault();
            move(event.key === 'j' ? 1 : -1);
            return;
        }
        const code = active.value;
        const el = rows().find((r) => r.dataset.row === code);
        if (code === null || el === undefined) {
            return;
        }
        if (event.key === 'Enter') {
            // A focused link or button keeps its own Enter.
            if (
                event.target instanceof Element &&
                event.target.closest('a, button, summary, [role="button"]') !== null
            ) {
                return;
            }
            if (options.open) {
                options.open(code);
            } else {
                el.querySelector<HTMLElement>('a[href]')?.click();
            }
        } else if (event.key === 'x' && options.select?.() === true) {
            const box = el.querySelector<HTMLInputElement>('input[type="checkbox"]');
            if (box === null || box.disabled) {
                return;
            }
            box.click();
        } else {
            const match = extra.find((k) => k.key === event.key && (k.when?.() ?? true));
            if (match === undefined) {
                return;
            }
            match.run(code);
        }
        event.preventDefault();
    }

    usePageKeys({
        shortcuts: () => [
            { keys: ['j', 'k'], label: 'Move to the next or previous row' },
            { keys: ['Enter'], label: options.openLabel ?? 'Open the active row' },
            ...(options.select?.() === true
                ? [{ keys: ['x'], label: 'Select or clear the active row' }]
                : []),
            ...extra
                .filter((k) => k.when?.() ?? true)
                .map((k) => ({ keys: [k.key], label: k.label })),
        ],
        focusFilter: () => {
            filterBar.value?.focus();
            return filterBar.value !== null;
        },
    });
    onMounted(() => document.addEventListener('keydown', onKey));
    onBeforeUnmount(() => document.removeEventListener('keydown', onKey));

    return {
        active,
        row: (code) => ({
            'data-row': code,
            'aria-current': active.value === code ? 'true' : undefined,
            class: { 'is-active': active.value === code },
        }),
    };
}
