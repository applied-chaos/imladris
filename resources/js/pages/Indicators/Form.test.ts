import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/indicators/new',
    props: {
        auth: {
            user: {
                username: 'j.okafor',
                display_name: 'Jo Okafor',
                is_admin: false,
                avatar_url: null,
            },
        },
        incident: {
            incident: {
                code: 'INC-0031',
                title: 'File-server intrusion',
                status: 'open',
                default_tlp: 'AMBER',
                default_pap: 'AMBER',
                your_role: 'analyst',
            },
            counts: {},
        },
    },
};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: defineComponent({ setup: () => () => null }),
    router: { visit: vi.fn(), reload: vi.fn(), on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

const post = vi.fn(async () => ({ indicator: { code: 'IN-001' } }));
const patch = vi.fn(async (_url: string, _body: Record<string, unknown>) => ({
    indicator: { code: 'IN-001' },
}));
vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    isStale: () => false,
    api: { get: async () => [], post, patch },
}));

const { default: IndicatorForm } = await import('./Form.vue');

const existing = {
    code: 'IN-001',
    pattern_type: 'stix',
    pattern: "[ipv4-addr:value = '203.0.113.9']",
    name: 'C2 address',
    description: '',
    valid_from: '2026-12-01T08:00:00Z',
    valid_until: null,
    indicator_types: [],
    kill_chain_phases: [],
    confidence: null,
    links: [],
    version: 2,
    tlp: 'AMBER',
    pap: 'AMBER',
    tlp_inherited: true,
    pap_inherited: true,
};

function open(indicator: Record<string, unknown> | null = null) {
    return mount(IndicatorForm, {
        props: {
            page: { detail: indicator === null ? null : { indicator }, agent: false } as never,
        },
    });
}

function labelled(wrapper: ReturnType<typeof open>, text: string) {
    const label = wrapper.findAll('label').find((l) => l.text().startsWith(text));
    if (label === undefined) {
        throw new Error(`No label ${text}`);
    }
    return wrapper.find(`[id="${label.attributes('for')}"]`);
}

describe('Indicator form', () => {
    beforeEach(() => {
        post.mockClear();
        patch.mockClear();
    });

    it('keeps optional fields behind one More fields disclosure, as the action form does', () => {
        const wrapper = open();
        const more = wrapper.findAll('details');
        expect(more).toHaveLength(1);
        expect(more[0]?.find('summary').text()).toContain('More fields');
        expect(more[0]?.attributes('open')).toBeUndefined();
        expect(wrapper.text()).not.toContain('Types and kill chain');
    });

    it('opens More fields when the Indicator already holds optional values', () => {
        expect(open(existing).find('details').attributes('open')).toBeDefined();
    });

    it('shows validity as UTC ISO text and sends what was typed as UTC', async () => {
        const wrapper = open(existing);
        const from = labelled(wrapper, 'Valid from (UTC)');
        expect(from.attributes('type')).toBeUndefined();
        expect((from.element as HTMLInputElement).value).toBe('2026-12-01 08:00');
        await labelled(wrapper, 'Valid until (UTC)').setValue('2026-12-31 23:00');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(patch).toHaveBeenCalledWith(
            '/api/incidents/INC-0031/indicators/IN-001',
            expect.objectContaining({ valid_until: '2026-12-31T23:00:00Z' }),
        );
        expect(patch.mock.calls[0]?.[1]).not.toHaveProperty('valid_from');
    });

    it('refuses a validity time it cannot read, without saving', async () => {
        const wrapper = open(existing);
        await labelled(wrapper, 'Valid until (UTC)').setValue('31/12/2026');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(patch).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Use the form 2026-12-03 07:30.');
    });
});
