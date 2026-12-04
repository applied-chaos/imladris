import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import Combobox from './Combobox.vue';

const options = [
    { value: 'l.ferreira', label: 'Lena Ferreira' },
    { value: 'k.mensah', label: 'K Mensah' },
];

function make() {
    return mount(Combobox, {
        props: { id: 'p', modelValue: '', options, label: 'People' },
        attachTo: document.body,
    });
}

describe('Combobox', () => {
    it('exposes combobox semantics and opens a listbox on focus, asking for a search', async () => {
        const w = make();
        const input = w.get('input');
        expect(input.attributes('role')).toBe('combobox');
        expect(input.attributes('aria-expanded')).toBe('false');
        await input.trigger('focus');
        expect(input.attributes('aria-expanded')).toBe('true');
        expect(w.emitted('search')).toEqual([['']]);
        expect(w.findAll('[role=option]')).toHaveLength(2);
        w.unmount();
    });

    it('moves with the arrow keys through aria-activedescendant and selects with Enter', async () => {
        const w = make();
        const input = w.get('input');
        await input.trigger('focus');
        await input.trigger('keydown', { key: 'ArrowDown' });
        await input.trigger('keydown', { key: 'ArrowDown' });
        const second = w.findAll('[role=option]')[1];
        expect(input.attributes('aria-activedescendant')).toBe(second?.attributes('id'));
        expect(second?.attributes('aria-selected')).toBe('true');
        await input.trigger('keydown', { key: 'Enter' });
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual(['k.mensah']);
        expect(input.attributes('aria-expanded')).toBe('false');
        w.unmount();
    });

    it('closes on Escape and emits typed text as the value and a search', async () => {
        const w = make();
        const input = w.get('input');
        await input.setValue('fer');
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual(['fer']);
        expect(w.emitted('search')?.at(-1)).toEqual(['fer']);
        await input.trigger('keydown', { key: 'Escape' });
        expect(input.attributes('aria-expanded')).toBe('false');
        w.unmount();
    });
});
