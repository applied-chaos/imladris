import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';
import { ignored, pageKeys, useListShortcuts } from './shortcuts';

const focusFilter = vi.fn();
const FilterStub = defineComponent({
    setup(_, { expose }) {
        expose({ focus: focusFilter });
        return () => h('input', { class: 'filter' });
    },
});

function host(opts: { select?: boolean; disabled?: string } = {}) {
    const zapped: string[] = [];
    const opened: string[] = [];
    const Host = defineComponent({
        setup() {
            const keys = useListShortcuts({
                select: () => opts.select ?? false,
                keys: [{ key: 'z', label: 'Zap the row', run: (c) => zapped.push(c) }],
            });
            return () =>
                h('div', [
                    h(FilterStub, { ref: 'filterBar' }),
                    h('table', [
                        h(
                            'tbody',
                            ['HO-001', 'HO-002', 'HO-003'].map((code) =>
                                h('tr', { key: code, ...keys.row(code) }, [
                                    h('td', [
                                        h('input', {
                                            type: 'checkbox',
                                            disabled: opts.disabled === code,
                                            'aria-label': `Select ${code}`,
                                        }),
                                    ]),
                                    h('td', [
                                        h(
                                            'a',
                                            {
                                                href: `#${code}`,
                                                onClick: (e: Event) => {
                                                    e.preventDefault();
                                                    opened.push(code);
                                                },
                                            },
                                            code,
                                        ),
                                    ]),
                                ]),
                            ),
                        ),
                    ]),
                ]);
        },
    });
    const wrapper = mount(Host, { attachTo: document.body });
    return { wrapper, zapped, opened };
}

function press(
    key: string,
    init: KeyboardEventInit = {},
    target: EventTarget = document,
): KeyboardEvent {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...init });
    target.dispatchEvent(event);
    return event;
}

const current = (): string | undefined =>
    document.querySelector<HTMLElement>('tr[aria-current="true"]')?.dataset.row;

afterEach(() => {
    document.body.innerHTML = '';
});

describe('useListShortcuts', () => {
    it('moves an active row with j and k, marked aria-current and is-active, and stops at the ends', async () => {
        const { wrapper } = host();
        press('j');
        await nextTick();
        expect(current()).toBe('HO-001');
        expect(document.querySelector('tr.is-active')?.getAttribute('data-row')).toBe('HO-001');
        press('j');
        press('j');
        press('j');
        await nextTick();
        expect(current()).toBe('HO-003');
        press('k');
        await nextTick();
        expect(current()).toBe('HO-002');
        wrapper.unmount();
    });

    it('opens the active row through its first link on Enter', async () => {
        const { wrapper, opened } = host();
        press('j');
        press('j');
        await nextTick();
        press('Enter');
        expect(opened).toEqual(['HO-002']);
        wrapper.unmount();
    });

    it('toggles the active row checkbox with x only where the list selects, never a disabled one', async () => {
        const { wrapper } = host({ select: true, disabled: 'HO-002' });
        press('j');
        await nextTick();
        press('x');
        const box = (code: string) =>
            document.querySelector<HTMLInputElement>(`[aria-label="Select ${code}"]`);
        expect(box('HO-001')?.checked).toBe(true);
        press('j');
        await nextTick();
        press('x');
        expect(box('HO-002')?.checked).toBe(false);
        wrapper.unmount();

        const plain = host();
        press('j');
        await nextTick();
        press('x');
        expect(
            document.querySelector<HTMLInputElement>('[aria-label="Select HO-001"]')?.checked,
        ).toBe(false);
        plain.wrapper.unmount();
    });

    it('runs page keys on the active row and lists them on the cheat sheet', async () => {
        const { wrapper, zapped } = host();
        press('z');
        expect(zapped).toEqual([]);
        press('j');
        await nextTick();
        press('z');
        expect(zapped).toEqual(['HO-001']);
        expect(pageKeys.value?.shortcuts().map((s) => s.label)).toContain('Zap the row');
        wrapper.unmount();
        expect(pageKeys.value).toBeNull();
    });

    it('lets / focus the filter bar', () => {
        const { wrapper } = host();
        expect(pageKeys.value?.focusFilter?.()).toBe(true);
        expect(focusFilter).toHaveBeenCalled();
        wrapper.unmount();
    });

    it('ignores keys while typing, with a modifier, or under an open dialog', async () => {
        const { wrapper } = host();
        const input = document.querySelector<HTMLInputElement>('input.filter');
        press('j', {}, input as HTMLInputElement);
        press('j', { ctrlKey: true });
        press('j', { metaKey: true });
        press('j', { altKey: true });
        const dialog = document.createElement('div');
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        document.body.append(dialog);
        press('j');
        await nextTick();
        expect(current()).toBeUndefined();
        dialog.remove();
        press('j');
        await nextTick();
        expect(current()).toBe('HO-001');
        wrapper.unmount();
    });
});

describe('ignored', () => {
    it('treats textarea, select and contenteditable as typing, and a plain element as not', () => {
        const seen: Record<string, boolean> = {};
        for (const [name, make] of [
            ['textarea', () => document.createElement('textarea')],
            ['select', () => document.createElement('select')],
            [
                'editable',
                () => {
                    const d = document.createElement('div');
                    d.setAttribute('contenteditable', 'true');
                    return d;
                },
            ],
            ['plain', () => document.createElement('div')],
        ] as const) {
            const el = make();
            document.body.append(el);
            el.addEventListener('keydown', (e) => {
                seen[name] = ignored(e as KeyboardEvent);
            });
            el.dispatchEvent(new KeyboardEvent('keydown', { key: 'j', bubbles: true }));
        }
        expect(seen).toEqual({ textarea: true, select: true, editable: true, plain: false });
    });
});
