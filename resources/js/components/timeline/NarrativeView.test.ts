import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { loadWidths, saveWidths } from '@/lib/columnWidths';
import NarrativeView from './NarrativeView.vue';

function event(i: number, over: Partial<App.Data.EventData> = {}): App.Data.EventData {
    const time = new Date(Date.UTC(2026, 10, 1) + i * 7 * 60_000)
        .toISOString()
        .replace('.000Z', 'Z');
    return {
        code: `EVT-${i + 1}`,
        kind: 'execution',
        actor_side: null,
        basis: null,
        confidence: null,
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
        sources: [],
        targets: [],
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

const mountView = (
    events: App.Data.EventData[],
    openCode: string | null = null,
    extra: Record<string, unknown> = {},
) => mount(NarrativeView, { props: { label: 'Timeline of INC-0001', events, openCode, ...extra } });

const host = (code: string, name: string): App.Data.ObservationRefData => ({
    code,
    kind: 'host',
    name,
});

afterEach(() => localStorage.clear());

describe('NarrativeView', () => {
    it('draws one line per Event: time, actor bar and Category, title, Source, Target, Confidence', () => {
        const wrapper = mountView([
            event(0, {
                actor_side: 'attacker',
                category: 'initial-access',
                confidence: 95,
                sources: [host('IP-001', '203.0.113.77')],
                targets: [host('HO-001', 'app-01'), host('HO-002', 'ctl-01')],
            }),
        ]);
        const row = wrapper.find('a.r');
        expect(row.find('.c-time').text()).toBe('00:00');
        expect(row.find('.actor-bar').classes()).toContain('actor--attacker');
        expect(row.find('.c-cat').text()).toContain('Attacker');
        expect(row.find('.c-cat').text()).toContain('Initial access');
        expect(row.find('.c-ev .tt').text()).toBe('Event 1');
        expect(row.find('.c-src').text()).toContain('203.0.113.77');
        expect(row.find('.c-tgt').text()).toContain('app-01');
        expect(row.find('.c-tgt').text()).toContain('+1');
        expect(row.find('.c-conf').text()).toContain('95');
        expect(row.find('.c-conf').classes()).not.toContain('low');
    });

    it('shows the kind when there is no Category, a dash for no Source, and low confidence plain', () => {
        const row = mountView([event(0, { confidence: 35 })]).find('a.r');
        expect(row.find('.c-cat').text()).toContain('Unknown');
        expect(row.find('.c-cat .cat').text()).toBe('Execution');
        expect(row.find('.c-src .none').text()).toBe('–');
        expect(row.find('.c-conf').text()).toContain('35');
        expect(row.find('.c-conf').classes()).not.toContain('low');
    });

    it('names every linked Source and Target in full on hover', () => {
        const long = 'very-long-hostname-01.example.test';
        const row = mountView([
            event(0, {
                sources: [host('HO-003', long)],
                targets: [host('HO-001', 'app-01'), host('HO-002', long)],
            }),
        ]).find('a.r');
        expect(row.find('.c-src').attributes('title')).toBe(`HO-003 ${long}`);
        expect(row.find('.c-tgt').attributes('title')).toBe(`HO-001 app-01\nHO-002 ${long}`);
    });

    it('flags only exceptions: basis other than measured (muted), review state, uncited; colour Tags only, two then +N', () => {
        const coloured = (name: string): App.Data.TagData => ({
            name,
            color: 'amber',
            scope: 'incident',
        });
        const wrapper = mountView([
            event(0, {
                basis: 'measured',
                tags: [{ name: 'waf', color: null, scope: 'incident' }],
            }),
            event(1, { basis: 'assumed', uncited: true, citation_count: 0 }),
            event(2, {
                basis: 'inferred',
                review_state: 'proposed',
                tags: [coloured('a'), coloured('b'), coloured('c')],
            }),
        ]);
        const rows = wrapper.findAll('a.r');
        expect(rows[0]?.find('.c-ev').text()).toBe('Event 1');
        expect(rows[1]?.find('.basis').text()).toBe('assumed');
        expect(rows[1]?.find('.basis').classes()).not.toContain('is-weak');
        expect(rows[1]?.find('.c-ev').text()).toContain('Uncited');
        expect(rows[2]?.find('.basis').classes()).not.toContain('is-weak');
        expect(rows[2]?.find('.c-ev').text()).toContain('Proposed');
        expect(rows[2]?.findAll('.r-tags .tag-chip')).toHaveLength(2);
        expect(rows[2]?.find('.r-tags .more').text()).toBe('+1');
    });

    it('shows the TLP tile only on an Event with its own marking', () => {
        const wrapper = mountView([event(0), event(1, { tlp: 'GREEN', tlp_inherited: false })]);
        const rows = wrapper.findAll('a.r');
        expect(rows[0]?.find('.tlp-dot').exists()).toBe(false);
        expect(rows[1]?.find('.tlp-dot').attributes('aria-label')).toBe('TLP:GREEN');
    });

    it('prints a short range as start–end in the time cell', () => {
        const row = mountView([event(0, { end_time: '2026-11-01T00:26:00Z' })]).find('a.r');
        expect(row.find('.c-time').text()).toBe('00:00–00:26');
    });

    it('pulls windows over an hour into a collapsed band and opens one from its bar', async () => {
        const wrapper = mountView([
            event(0, { title: 'Long probe', end_time: '2026-11-02T00:00:00Z' }),
            event(1),
        ]);
        expect(wrapper.findAll('a.r')).toHaveLength(1);
        const toggle = wrapper.find('.band-toggle');
        expect(toggle.text()).toContain('Ongoing windows · 1');
        expect(toggle.text()).toContain('1 Nov 00:00 to 2 Nov 00:00');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        await toggle.trigger('click');
        const bar = wrapper.find('a.band-row');
        expect(bar.text()).toContain('Long probe');
        await bar.trigger('click');
        expect(wrapper.emitted('open')).toEqual([['EVT-1']]);
    });

    it('opens the band when the open Event is a window', () => {
        const wrapper = mountView([event(0, { end_time: '2026-11-02T00:00:00Z' })], 'EVT-1');
        expect(wrapper.find('.band-toggle').attributes('aria-expanded')).toBe('true');
        expect(wrapper.find('a.band-row').attributes('aria-current')).toBe('true');
    });

    it('keys the actor bars with counts and the TLP default first', () => {
        const key = mountView([event(0)], null, {
            defaultTlp: 'RED',
            actorCounts: [
                { value: 'attacker', label: 'Attacker', count: 23 },
                { value: 'responder', label: 'Responder', count: 0 },
                { value: 'unknown', label: 'Unknown', count: 3 },
            ],
        }).find('.key');
        expect(key.text()).toContain('Attacker 23');
        expect(key.text()).not.toContain('Responder');
        expect(key.text()).toContain('Unknown 3');
        expect(key.findAll('.tlp-dot').map((d) => d.attributes('aria-label'))).toEqual([
            'TLP:RED',
            'TLP:AMBER',
            'TLP:GREEN',
            'TLP:CLEAR',
        ]);
        expect(key.text()).toContain('RED unless marked:');
    });

    it('draws a status Event as one full-width row with the change and reason', () => {
        const wrapper = mountView([
            event(0, {
                kind: 'incident_status',
                author: 'lead',
                description: 'Incident status changed from open to contained: host isolated',
                uncited: true,
            }),
        ]);
        const row = wrapper.find('a.r');
        expect(row.classes()).toContain('r-status');
        expect(row.text()).toContain('Incident status changed from Open to Contained');
        expect(row.text()).toContain('host isolated');
        expect(row.find('.c-src').exists()).toBe(false);
        expect(row.text()).not.toContain('Uncited');
    });

    it('resizes Time, Category, Source, Target and Conf. into grid variables kept as timeline-narrative', async () => {
        saveWidths('timeline-narrative', { target: 200 });
        const wrapper = mountView([event(0)]);
        const grips = wrapper.findAll('.r-head .col-grip');
        expect(grips.map((g) => g.attributes('aria-label'))).toEqual([
            'Resize Time',
            'Resize Category',
            'Resize Source',
            'Resize Target',
            'Resize Conf.',
        ]);
        expect(wrapper.find('section').attributes('style')).toContain('--w-tgt: 200px');
        await grips[0]?.trigger('keydown', { key: 'ArrowRight' });
        expect(wrapper.find('section').attributes('style')).toContain('--w-time: 128px');
        expect(loadWidths('timeline-narrative')).toEqual({ target: 200, time: 128 });
        await wrapper.find('.reset-widths').trigger('click');
        expect(loadWidths('timeline-narrative')).toEqual({});
        expect(wrapper.find('.reset-widths').exists()).toBe(false);
    });

    it('opens an Event on click', async () => {
        const wrapper = mountView([event(0)]);
        await wrapper.find('a.r').trigger('click');
        expect(wrapper.emitted('open')).toEqual([['EVT-1']]);
    });

    it('labels each day with its year and count', () => {
        expect(
            mountView([event(0), event(1)])
                .find('.s-day')
                .text(),
        ).toBe('Sun 1 Nov 2026 · 2 Events');
    });

    it('renders 5000 Events progressively with the count shown, and Show all loads the rest', async () => {
        const many = Array.from({ length: 5000 }, (_, i) => event(i));
        const wrapper = mountView(many);
        expect(wrapper.findAll('a.r')).toHaveLength(250);
        expect(wrapper.find('.s-more').text()).toContain('Showing 250 of 5000 Events');
        await wrapper.find('.s-more button').trigger('click');
        expect(wrapper.findAll('a.r')).toHaveLength(500);
    });

    it('draws far enough to include the open Event', () => {
        const many = Array.from({ length: 1000 }, (_, i) => event(i));
        const wrapper = mountView(many, 'EVT-700');
        expect(wrapper.find('[data-event="EVT-700"]').exists()).toBe(true);
    });
});
