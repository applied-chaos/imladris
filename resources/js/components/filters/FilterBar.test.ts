import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

const fields: App.Data.FilterFieldData[] = [
    { name: 'state', values: ['proposed', 'accepted', 'rejected'], hint: '', compares: false },
    {
        name: 'support',
        values: ['supported', 'unsupported', 'refuted', 'cycle'],
        hint: '',
        compares: false,
    },
    { name: 'confidence', values: [], hint: '>=60 or 20..80', compares: true },
    { name: 'agent', values: ['agent'], hint: 'username, or agent', compares: false },
];
const get = vi.fn(async () => ({ list: 'findings', fields }));
vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    api: { get: (...args: unknown[]) => get(...(args as [])) },
}));

const { default: FilterBar } = await import('./FilterBar.vue');
const { forgetFilterFields } = await import('./fields');

const segments = [
    { value: 'all', label: 'All', count: 9 },
    { value: 'supported', label: 'Supported', count: 4 },
    { value: 'refuted', label: 'Refuted', count: 1 },
];

function make(props: Record<string, unknown> = {}) {
    return mount(FilterBar, {
        props: {
            filter: '',
            list: 'findings',
            incident: 'INC-0001',
            label: 'Filter Findings',
            ...props,
        },
        attachTo: document.body,
    });
}

const applied = (w: ReturnType<typeof make>) => w.emitted('apply')?.at(-1)?.[0];

afterEach(() => {
    forgetFilterFields();
    get.mockClear();
    document.body.innerHTML = '';
});

describe('FilterBar', () => {
    it('shows applied terms as chips, keeps free text in the input, and removes a chip', async () => {
        const w = make({ filter: 'state:accepted -tag:noise beacon' });
        expect(w.get('input').element.value).toBe('beacon');
        const chips = w.findAll('.filter-chip.is-set');
        expect(chips.map((c) => c.text())).toEqual(['state:accepted', '-tag:noise']);
        await w.get('[aria-label="Remove filter state:accepted"]').trigger('click');
        expect(applied(w)).toBe('-tag:noise beacon');
        await w.get('button.link-btn').trigger('click');
        expect(applied(w)).toBe('');
    });

    it('applies the typed text and terms on Enter, keeping applied terms', async () => {
        const w = make({ filter: 'state:accepted' });
        await w.get('input').setValue('confidence:>=60 "lateral move');
        await w.get('form').trigger('submit');
        expect(applied(w)).toBe('state:accepted confidence:>=60 "lateral move"');
    });

    it('drives a grammar field from the segments and hides its chip', async () => {
        const w = make({
            filter: 'support:refuted state:accepted',
            segments,
            segmentField: 'support',
            segmentLabel: 'Support',
        });
        expect(w.find('[aria-pressed="true"]').text()).toContain('Refuted');
        expect(w.findAll('.filter-chip.is-set').map((c) => c.text())).toEqual(['state:accepted']);
        await w.findAll('.seg button')[1]?.trigger('click');
        expect(applied(w)).toBe('state:accepted support:supported');
        await w.findAll('.seg button')[0]?.trigger('click');
        expect(applied(w)).toBe('state:accepted');
    });

    it('emits update:segment when the segments are not a grammar field', async () => {
        const w = make({ segments, segment: 'all' });
        await w.findAll('.seg button')[2]?.trigger('click');
        expect(w.emitted('update:segment')).toEqual([['refuted']]);
        expect(w.emitted('apply')).toBeUndefined();
    });

    it('loads the fields on focus and completes a field, then a value, from the keyboard', async () => {
        const w = make();
        const input = w.get('input');
        await input.trigger('focus');
        await flushPromises();
        expect(get).toHaveBeenCalledWith('/api/incidents/INC-0001/filters/fields?list=findings');
        await input.setValue('sta');
        expect(input.attributes('role')).toBe('combobox');
        expect(input.attributes('aria-expanded')).toBe('true');
        expect(w.findAll('[role=option]').map((o) => o.find('.mono').text())).toEqual(['state:']);
        await input.trigger('keydown', { key: 'ArrowDown' });
        expect(input.attributes('aria-activedescendant')).toBe(
            w.get('[role=option]').attributes('id'),
        );
        await input.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(input.element.value).toBe('state:');
        expect(w.findAll('[role=option]').map((o) => o.text())).toEqual([
            'proposed',
            'accepted',
            'rejected',
        ]);
        await input.trigger('keydown', { key: 'ArrowDown' });
        await input.trigger('keydown', { key: 'ArrowDown' });
        await input.trigger('keydown', { key: 'Tab' });
        await flushPromises();
        expect(input.element.value).toBe('state:accepted ');
        expect(input.attributes('aria-expanded')).toBe('false');
        expect(w.emitted('apply')).toBeUndefined();
    });

    it('closes suggestions on Escape without leaving the field', async () => {
        const w = make();
        await w.get('input').trigger('focus');
        await flushPromises();
        await w.get('input').setValue('s');
        expect(w.get('input').attributes('aria-expanded')).toBe('true');
        await w.get('input').trigger('keydown', { key: 'Escape' });
        expect(w.get('input').attributes('aria-expanded')).toBe('false');
    });

    it('fetches the field list once per list and Incident', async () => {
        const a = make();
        await a.get('input').trigger('focus');
        const b = make();
        await b.get('input').trigger('focus');
        await flushPromises();
        expect(get).toHaveBeenCalledTimes(1);
    });

    it('lists every field from the registry under "?" and inserts one into the input', async () => {
        const w = make({ filter: 'beacon' });
        await w.get('[aria-label="Filter fields"]').trigger('click');
        await flushPromises();
        const dialog = w.get('[role=dialog][aria-label="Filter fields"]');
        expect(dialog.findAll('dt').map((d) => d.text())).toEqual([
            'state:',
            'support:',
            'confidence: ≥',
            'agent:',
        ]);
        expect(dialog.text()).toContain('>=60 or 20..80');
        await dialog.get('[aria-label="Add confidence:"]').trigger('click');
        expect(w.get('input').element.value).toBe('beacon confidence:');
        expect(w.find('[role=dialog][aria-label="Filter fields"]').exists()).toBe(false);
    });

    it('offers enumerable values under More, with page values added, and toggles a term', async () => {
        const w = make({
            filter: 'state:accepted',
            segments,
            segmentField: 'support',
            values: { agent: ['agent:enrich'] },
        });
        await w.get('button[aria-haspopup="dialog"]').trigger('click');
        await flushPromises();
        const more = w.get('[role=dialog][aria-label="More filters"]');
        expect(more.findAll('fieldset legend').map((g) => g.text())).toEqual(['State', 'Agent']);
        expect((more.findAll('fieldset')[1]?.findAll('button') ?? []).map((b) => b.text())).toEqual(
            ['agent:enrich', 'agent'],
        );
        const accepted = more.get('button[title="state:accepted"]');
        expect(accepted.attributes('aria-pressed')).toBe('true');
        await more.get('button[title="state:proposed"]').trigger('click');
        expect(applied(w)).toBe('state:proposed');
    });

    it('limits More to the fields the page names, in its order', async () => {
        const w = make({ more: ['agent', 'state'] });
        await w.get('button[aria-haspopup="dialog"]').trigger('click');
        await flushPromises();
        expect(w.findAll('.fb-group legend').map((g) => g.text())).toEqual(['Agent', 'State']);
    });

    it('shows the server filter error as an alert', () => {
        const w = make({ filter: 'nope:1', error: 'Unknown filter field "nope"' });
        expect(w.get('[role=alert]').text()).toBe('Unknown filter field "nope"');
        expect(w.findAll('.filter-chip.is-set').map((c) => c.text())).toEqual(['nope:1']);
    });
});
