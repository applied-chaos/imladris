import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const admin = { username: 'r.hale', display_name: 'Rae Hale', is_admin: true, avatar_url: null };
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

function shell(
    url: string,
    user = admin,
    capabilities: string[] = ['incident.view', 'entity.read', 'vulnerability.read'],
) {
    page.url = url;
    page.props = { auth: { user, capabilities } };
    return mount(AppLayout, { props: { global: true } });
}

describe('AppLayout top bar', () => {
    it('marks only the current area', () => {
        const current = (url: string) =>
            shell(url)
                .findAll('nav[aria-label="Main"] a[aria-current="page"]')
                .map((link) => link.text());
        expect(current('/')).toEqual(['Home']);
        expect(current('/settings/allowlist')).toEqual(['System settings']);
    });

    it('hides areas the person holds no Capability for on any Incident', () => {
        const labels = (capabilities: string[]) =>
            shell('/', admin, capabilities)
                .findAll('nav[aria-label="Main"] a')
                .map((link) => link.text());
        expect(labels([])).toEqual(['Home', 'Incidents', 'System settings']);
        expect(labels(['incident.view'])).toEqual([
            'Home',
            'Incidents',
            'Search',
            'System settings',
        ]);
    });

    it('offers the same areas in the menu that replaces the nav on narrow screens', async () => {
        const wrapper = shell('/settings/allowlist', admin, ['incident.view']);
        await wrapper.get('button[aria-label="Main menu"]').trigger('click');
        expect(
            wrapper.findAll('[role="menu"] [role="menuitem"]').map((item) => item.text()),
        ).toEqual(['Home', 'Incidents', 'Search', 'System settings']);
        expect(wrapper.get('[role="menu"] [aria-current="page"]').text()).toBe('System settings');
    });

    it('shows System settings and the Admin label to Admins only', () => {
        expect(shell('/').find('.top-user small').text()).toBe('Admin');
        const person = shell('/', { ...admin, is_admin: false });
        expect(person.text()).not.toContain('System settings');
        expect(person.find('.top-user small').exists()).toBe(false);
    });
});
