import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { loadWidths, saveWidths } from '@/lib/columnWidths';
import DataTable from './DataTable.vue';

vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ component: 'Things/Index' }) }));

const head = () =>
    h('tr', [
        h('th', { class: 'check' }, [h('input', { type: 'checkbox' })]),
        h('th', 'Name'),
        h('th', { 'data-col': 'kind' }, 'Kind (sorted)'),
        h('th', ''),
    ]);
const mountTable = (props: Record<string, unknown> = {}) =>
    mount(DataTable, {
        attachTo: document.body,
        props: { caption: 'Things in INC-0002', ...props },
        slots: { head, default: () => h('tr', [h('td'), h('td', 'a'), h('td', 'b'), h('td')]) },
    });

beforeEach(() => {
    vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
        width: 100,
        height: 30,
        x: 0,
        y: 0,
        top: 0,
        left: 0,
        right: 100,
        bottom: 30,
        toJSON: () => ({}),
    });
});
afterEach(() => {
    localStorage.clear();
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('DataTable column resizing', () => {
    it('gives every named header a labelled separator, not the checkbox or empty ones', async () => {
        const wrapper = mountTable();
        await vi.waitFor(() => expect(wrapper.findAll('.col-grip')).toHaveLength(2));
        const grips = wrapper.findAll('.col-grip');
        expect(grips.map((g) => g.attributes('aria-label'))).toEqual([
            'Resize Name',
            'Resize kind',
        ]);
        expect(grips[0]?.attributes('role')).toBe('separator');
        expect(grips[0]?.attributes('aria-orientation')).toBe('vertical');
        expect(grips[0]?.attributes('tabindex')).toBe('0');
        expect(wrapper.find('table').attributes('style')).toBeUndefined();
    });

    it('fixes the layout on a drag and saves the dragged width by column id under the page and caption', async () => {
        const wrapper = mountTable();
        await vi.waitFor(() => expect(wrapper.findAll('.col-grip')).toHaveLength(2));
        await wrapper.findAll('.col-grip')[1]?.trigger('pointerdown', { clientX: 300 });
        window.dispatchEvent(new MouseEvent('pointermove', { clientX: 380 }));
        window.dispatchEvent(new MouseEvent('pointerup', { clientX: 380 }));
        await vi.waitFor(() =>
            expect(loadWidths('Things/Index:Things in *')).toEqual({ kind: 180 }),
        );
        expect(wrapper.find('table').attributes('style')).toContain('table-layout: fixed');
        expect(wrapper.findAll('col').map((c) => c.attributes('style'))).toEqual([
            'width: 100px;',
            'width: 100px;',
            'width: 180px;',
            'width: 100px;',
        ]);
        expect(wrapper.text()).toContain('Reset column widths');
    });

    it('restores saved widths on mount and resets them', async () => {
        saveWidths('own', { Name: 240 });
        const wrapper = mountTable({ storageKey: 'own' });
        await vi.waitFor(() => expect(wrapper.findAll('col')).toHaveLength(4));
        expect(wrapper.findAll('col')[1]?.attributes('style')).toBe('width: 240px;');
        await wrapper
            .findAll('button')
            .find((b) => b.text() === 'Reset column widths')
            ?.trigger('click');
        expect(loadWidths('own')).toEqual({});
        await vi.waitFor(() => expect(wrapper.find('table').attributes('style')).toBeUndefined());
    });

    it('resizes from the keyboard and resets a column on double-click', async () => {
        const wrapper = mountTable({ storageKey: 'keys' });
        await vi.waitFor(() => expect(wrapper.findAll('.col-grip')).toHaveLength(2));
        const grip = () => wrapper.findAll('.col-grip')[0];
        await grip()?.trigger('keydown', { key: 'ArrowRight', shiftKey: true });
        await grip()?.trigger('keydown', { key: 'ArrowLeft' });
        expect(loadWidths('keys')).toEqual({ Name: 148 });
        await vi.waitFor(() => expect(grip()?.attributes('aria-valuenow')).toBe('148'));
        await grip()?.trigger('dblclick');
        expect(loadWidths('keys')).toEqual({});
    });
});
