import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/evidence/new',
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
                default_pap: 'GREEN',
                your_role: 'analyst',
            },
            counts: {},
        },
    },
};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: defineComponent({ setup: () => () => null }),
    router: { visit: vi.fn(), on: () => () => undefined },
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
    api: { get: async () => ({ path: 'inline' }) },
}));

const { default: NewEvidence } = await import('./New.vue');

function open() {
    return mount(NewEvidence, {
        props: {
            page: {
                members: [{ username: 'j.okafor', role: 'analyst' }],
                threshold_bytes: 64_000_000,
                may_loosen: false,
            } as never,
        },
    });
}

const markingsToggle = (wrapper: ReturnType<typeof open>) =>
    wrapper.findAll('button').find((b) => b.text() === 'Change markings');

describe('Add Evidence markings', () => {
    it('shows the inherited markings and keeps the pickers closed', () => {
        const wrapper = open();
        expect(wrapper.text()).toContain('TLP:AMBER');
        expect(wrapper.text()).toContain('PAP:GREEN');
        expect(wrapper.find('fieldset.marking-picker').exists()).toBe(false);
        expect(markingsToggle(wrapper)?.attributes('aria-expanded')).toBe('false');
    });

    it('opens the TLP and PAP pickers from Change markings', async () => {
        const wrapper = open();
        const toggle = markingsToggle(wrapper);
        expect(toggle).toBeDefined();
        await toggle?.trigger('click');
        expect(wrapper.findAll('fieldset.marking-picker')).toHaveLength(2);
        expect(wrapper.text()).not.toContain('Change markings');
    });
});
