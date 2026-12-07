import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/observations/HO-001/merge',
    props: {
        auth: {
            user: {
                username: 'j.okafor',
                display_name: 'Jo Okafor',
                kind: 'human',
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

vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    isStale: () => false,
    api: { get: vi.fn(async () => []), post: vi.fn() },
}));

const { default: Merge } = await import('./Merge.vue');

describe('Merge page', () => {
    it('has no personal role line and no step numbers before the comparison exists', async () => {
        const wrapper = mount(Merge, {
            props: {
                subject: { code: 'HO-001', kind: 'host', name: 'app-01' },
                candidates: [{ code: 'HO-002', kind: 'host', name: 'app-01.example' }],
                absorb: '',
            },
        });
        await flushPromises();
        expect(wrapper.text()).not.toContain('Merging is for people');
        expect(wrapper.text()).not.toContain('so you can do both');
        const headings = wrapper.findAll('h2').map((h2) => h2.text());
        expect(headings).toContain('Compare');
        expect(headings.some((t) => /^\d\./.test(t))).toBe(false);
    });
});
