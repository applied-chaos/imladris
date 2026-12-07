import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/members',
    props: {
        reverb: null,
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
                title: 'Finance file-server intrusion',
                status: 'contained',
                default_tlp: 'AMBER',
                your_role: 'lead',
            },
            counts: {
                observations: 48,
                evidence: 22,
                findings: 9,
                events: 113,
                review: 9,
                indicators: 4,
                actions: 6,
            },
        },
    },
};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    router: { on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

const { default: IncidentLayout } = await import('./IncidentLayout.vue');
const { sections } = await import('@/lib/nav');

describe('IncidentLayout', () => {
    const wrapper = mount(IncidentLayout, { slots: { default: '<p id="body">page</p>' } });

    it('shows the live updates indicator', () => {
        expect(wrapper.find('.live-status').text()).toMatch(/Live updates|Connecting/);
    });

    it('shows the switcher with code, title, status and TLP', () => {
        const switcher = wrapper.find('.inc-switch');
        expect(switcher.text()).toContain('INC-0031');
        expect(switcher.text()).toContain('Finance file-server intrusion');
        expect(switcher.text()).toContain('Contained');
        expect(switcher.text()).toContain('TLP:AMBER');
    });

    it('lists only enabled sections and marks the current one', () => {
        const links = wrapper.findAll('.sidenav nav a').map((a) => a.text());
        const enabled = sections.filter((section) => section).map((section) => section.label);
        expect(links.map((text) => enabled.find((label) => text.startsWith(label)))).toEqual(
            enabled,
        );
        expect(wrapper.find('.sidenav a[aria-current="page"]').text()).toBe('Settings');
        expect(wrapper.findAll('.sidenav .side-label').map((l) => l.text())).toEqual([
            'Resources',
            'Manage',
        ]);
    });

    it('counts Indicators and Actions beside their links', () => {
        const link = (label: string) =>
            wrapper.findAll('.sidenav nav a').find((a) => a.text().startsWith(label));
        expect(link('Indicators')?.find('.count').text()).toBe('4');
        expect(link('Actions')?.find('.count').text()).toBe('6');
    });

    it('has a skip link, a labelled main landmark, the user and the page body', () => {
        expect(wrapper.find('a.skip-link').attributes('href')).toBe('#main');
        expect(wrapper.find('main#main #body').exists()).toBe(true);
        expect(wrapper.find('.top-user').text()).toContain('Jo Okafor');
        expect(wrapper.find('.top-user small').text()).toBe('Lead in INC-0031');
        expect(wrapper.find('header nav[aria-label="Main"]').exists()).toBe(true);
    });
});
