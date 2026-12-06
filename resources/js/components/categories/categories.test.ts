import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryLabel from './CategoryLabel.vue';
import CategoryPicker from './CategoryPicker.vue';

function cat(name: string, retired = false): App.Data.CategoryData {
    return { id: name, subject: 'event', kind: null, name, retired, version: 1 };
}

function reply(body: unknown) {
    return new Response(JSON.stringify(body), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
    });
}

afterEach(() => vi.restoreAllMocks());

describe('CategoryPicker', () => {
    it('lists active names and emits the choice', async () => {
        const fetch = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(reply([cat('lateral-movement'), cat('exfiltration')]));
        const wrapper = mount(CategoryPicker, {
            props: { subject: 'event', kind: null, modelValue: null },
        });
        await flushPromises();
        expect(String(fetch.mock.calls[0]?.[0])).toContain('/api/categories?subject=event');
        expect(wrapper.findAll('option').map((o) => o.text())).toEqual([
            'None',
            'lateral-movement',
            'exfiltration',
        ]);
        await wrapper.find('select').setValue('exfiltration');
        expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['exfiltration']);
        await wrapper.find('select').setValue('');
        expect(wrapper.emitted('update:modelValue')?.[1]).toEqual([null]);
    });

    it('keeps a retired current value, marked', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(reply([cat('exfiltration')]));
        const wrapper = mount(CategoryPicker, {
            props: { subject: 'event', kind: null, modelValue: 'old' },
        });
        await flushPromises();
        expect(wrapper.findAll('option').map((o) => o.text())).toContain('old (retired)');
        expect((wrapper.find('select').element as HTMLSelectElement).value).toBe('old');
    });

    it('renders nothing when the list is empty and nothing is held', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(reply([]));
        const wrapper = mount(CategoryPicker, {
            props: { subject: 'observation', kind: 'host', modelValue: null },
        });
        await flushPromises();
        expect(wrapper.find('select').exists()).toBe(false);
    });
});

describe('CategoryLabel', () => {
    it('marks a retired Category', () => {
        expect(
            mount(CategoryLabel, { props: { category: 'old', retired: true } }).text(),
        ).toContain('(retired)');
        expect(
            mount(CategoryLabel, { props: { category: 'x', retired: false } }).text(),
        ).not.toContain('retired');
    });
});
