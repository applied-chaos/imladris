import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import NarrativeView from './NarrativeView.vue';

function event(i: number, over: Partial<App.Data.EventData> = {}): App.Data.EventData {
    const time = new Date(Date.UTC(2026, 10, 1) + i * 7 * 60_000)
        .toISOString()
        .replace('.000Z', 'Z');
    return {
        code: `EVT-${i + 1}`,
        kind: 'execution',
        title: `Event ${i + 1}`,
        description: `Event ${i + 1}`,
        description_html: '',
        time,
        end_time: null,
        recorded_time: time,
        precision: 'second',
        original_timestamp: '',
        source_zone: 'UTC',
        skew: null,
        other_skew_hosts: [],
        hosts: [],
        user_accounts: [],
        observations: [],
        threat_actors: [],
        attack_patterns: [],
        software: [],
        author: 'analyst',
        author_kind: 'human',
        recorded_at: time,
        citation_count: 1,
        uncited: false,
        review_state: 'accepted',
        version: 1,
        tlp: 'AMBER',
        pap: 'AMBER',
        tlp_inherited: true,
        pap_inherited: true,
        tags: [],
        category: null,
        category_retired: false,
        highlight: null,
        ...over,
    };
}

const mountView = (events: App.Data.EventData[], openCode: string | null = null) =>
    mount(NarrativeView, { props: { label: 'Timeline of INC-0001', events, openCode } });

describe('NarrativeView', () => {
    it('shows badges only where a row differs from the norm', () => {
        const wrapper = mountView([
            event(0),
            event(1, { uncited: true, citation_count: 0 }),
            event(2, { review_state: 'proposed', tlp: 'RED', tlp_inherited: false }),
        ]);
        const rows = wrapper.findAll('a.s-row');
        expect(rows[0]?.find('.s-flags').text()).toBe('');
        expect(rows[1]?.find('.s-flags').text()).toBe('Uncited');
        expect(rows[2]?.find('.s-flags').text()).toContain('Proposed');
        expect(rows[2]?.find('.s-flags').text()).toContain('TLP:RED');
        expect(wrapper.text()).not.toContain('TLP:AMBER');
    });

    it('draws a status Event as a milestone with its status, previous status and reason', () => {
        const wrapper = mountView([
            event(0, {
                kind: 'incident_status',
                author: 'lead',
                description: 'Incident status changed from open to contained: host isolated',
                uncited: true,
            }),
        ]);
        const row = wrapper.find('a.s-row');
        expect(row.classes()).toContain('s-status');
        expect(row.text()).toContain('Contained');
        expect(row.text()).toContain('from Open');
        expect(row.text()).toContain('host isolated');
        expect(row.find('.s-flags').text()).toBe('');
    });

    it('opens an Event on click', async () => {
        const wrapper = mountView([event(0)]);
        await wrapper.find('a.s-row').trigger('click');
        expect(wrapper.emitted('open')).toEqual([['EVT-1']]);
    });

    it('renders 5000 Events progressively with the count shown, and Show all loads the rest', async () => {
        const many = Array.from({ length: 5000 }, (_, i) => event(i));
        const wrapper = mountView(many);
        expect(wrapper.findAll('a.s-row')).toHaveLength(250);
        expect(wrapper.find('.s-more').text()).toContain('Showing 250 of 5000 Events');
        await wrapper.find('.s-more button').trigger('click');
        expect(wrapper.findAll('a.s-row')).toHaveLength(500);
    });

    it('draws far enough to include the open Event', () => {
        const many = Array.from({ length: 1000 }, (_, i) => event(i));
        const wrapper = mountView(many, 'EVT-700');
        expect(wrapper.find('[data-event="EVT-700"]').exists()).toBe(true);
    });
});
