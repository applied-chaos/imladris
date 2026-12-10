import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const user = { username: 'j.okafor', display_name: 'Jo Okafor', is_admin: false, avatar_url: null };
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

const { default: IncidentLayout } = await import('./IncidentLayout.vue');

const everything: App.Incidents.Capability[] = [
    'incident.view',
    'timeline.read',
    'evidence.read',
    'evidence.read_derived',
    'assertion.read',
    'investigation.read',
    'report.read',
];
const counts: App.Data.SectionCountsData = {
    evidence: 22,
    assertions: 9,
    review: 3,
    investigations: 2,
    reports: 0,
};

function layout(url: string, incident: App.Data.IncidentNavigationData | null) {
    page.url = url;
    page.props = { auth: { user, capabilities: [] }, reverb: null, incident };
    return mount(IncidentLayout, { slots: { default: '<p id="body">page</p>' } });
}

const nav = (
    capabilities = everything,
    sectionCounts = counts,
): App.Data.IncidentNavigationData => ({
    reference: 'INC-31',
    title: 'Finance file-server intrusion',
    capabilities,
    counts: sectionCounts,
});
const labels = (wrapper: ReturnType<typeof layout>) =>
    wrapper.findAll('.sidenav nav a').map((a) => a.find('.label').text());

describe('IncidentLayout', () => {
    it('heads the sidenav with the Incident, linking back to the Incident list', () => {
        const head = layout('/incidents/INC-31', nav()).find('.sidenav a.inc-switch');
        expect(head.attributes('href')).toBe('/incidents');
        expect(head.find('.mono').text()).toBe('INC-31');
        expect(head.text()).toContain('Finance file-server intrusion');
    });

    it('lists every section the viewer can open and marks the current one', () => {
        const wrapper = layout('/incidents/INC-31/evidence/EVD-4', nav());
        expect(labels(wrapper)).toEqual([
            'Overview',
            'Timeline',
            'Evidence',
            'Assertions',
            'Review queue',
            'Investigations',
            'Reports',
        ]);
        const current = wrapper.findAll('.sidenav a[aria-current="page"]');
        expect(current.map((a) => a.find('.label').text())).toEqual(['Evidence']);
        expect(current[0]?.attributes('href')).toBe('/incidents/INC-31/evidence');
    });

    it('hides sections whose Capability the viewer lacks on this Incident', () => {
        const wrapper = layout(
            '/incidents/INC-31',
            nav(
                [
                    'incident.view',
                    'evidence.read_derived',
                    'assertion.read',
                    'timeline.read',
                    'report.read',
                ],
                {
                    ...counts,
                    investigations: null,
                },
            ),
        );
        expect(labels(wrapper)).not.toContain('Investigations');
        expect(labels(wrapper)).toContain('Evidence');
    });

    it('shows counts beside their links, accents waiting review, and omits a missing count', () => {
        const wrapper = layout('/incidents/INC-31', nav(everything, { ...counts, reports: null }));
        const link = (label: string) =>
            wrapper.findAll('.sidenav nav a').find((a) => a.find('.label').text() === label);
        expect(link('Evidence')?.find('.count').text()).toBe('22');
        expect(link('Review queue')?.find('.count').classes()).toContain('count--accent');
        expect(link('Assertions')?.find('.count').classes()).not.toContain('count--accent');
        expect(link('Reports')?.find('.count').exists()).toBe(false);
        expect(link('Overview')?.find('.count').exists()).toBe(false);
    });

    it('drops the sidenav on a page with no authorised Incident', () => {
        const wrapper = layout('/incidents', null);
        expect(wrapper.find('.sidenav').exists()).toBe(false);
        expect(wrapper.find('.app').classes()).toContain('app--global');
        expect(wrapper.find('main#main #body').exists()).toBe(true);
    });
});
