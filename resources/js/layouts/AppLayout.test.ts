import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const admin = { username: 'r.hale', display_name: 'Rae Hale', is_admin: true, avatar_url: null };
const incident = {
    incident: {
        code: 'INC-0002',
        title: 'Test',
        status: 'open',
        default_tlp: 'AMBER',
        your_role: 'lead',
    },
    counts: {},
};
const page: { url: string; props: Record<string, unknown> } = { url: '/', props: {} };

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    router: { on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { attrs, slots }) =>
            () =>
                h('a', { ...attrs, href: props.href }, slots.default?.()),
    }),
}));

const { default: AppLayout } = await import('./AppLayout.vue');

function shell(url: string, withIncident = false, global = true) {
    page.url = url;
    page.props = {
        auth: { user: admin },
        review_total: 0,
        incident: withIncident ? incident : null,
    };
    return mount(AppLayout, { props: { global } });
}

describe('AppLayout top bar', () => {
    it('names the admin area as its pages do and marks it on every one of them', () => {
        for (const url of ['/settings', '/settings/categories', '/admin/retention']) {
            const current = shell(url).find('nav[aria-label="Main"] a[aria-current="page"]');
            expect(current.text()).toBe('System settings');
        }
    });

    it('says which Incident a role belongs to', () => {
        expect(shell('/incidents/INC-0002', true, false).find('.top-user small').text()).toBe(
            'Lead in INC-0002',
        );
        expect(shell('/settings').find('.top-user small').text()).toBe('Admin');
    });
});
