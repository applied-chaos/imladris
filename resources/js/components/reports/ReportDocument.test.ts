import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import ReportDocument from './ReportDocument.vue';

vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ component: 'Reports/Show' }) }));

const omitted: App.Data.ReportOmittedData = {
    findings_not_supported: 0,
    findings_refuted: 0,
    findings_unreviewed: 0,
    events_not_supported: 0,
    events_unreviewed: 0,
    above_ceiling: 0,
    citations_withheld: 0,
    actions_not_supported: 0,
    actions_abandoned: 0,
    actions_unreviewed: 0,
    indicators_not_supported: 0,
    indicators_unreviewed: 0,
    excluded_by_selection: 0,
};

const statement = (over: Partial<App.Data.ReportStatementData>): App.Data.ReportStatementData => ({
    code: 'FD-001',
    text: '',
    detail: '',
    time: null,
    confidence: null,
    footnotes: [],
    title: '',
    context: '',
    category: null,
    actor_side: null,
    basis: null,
    ...over,
});

const note = (n: number): App.Data.ReportFootnoteData => ({
    n,
    kind: 'evidence',
    reference: 'EV-001',
    title: 'auth.log from app-01',
    sha256: '',
    stance: 'supports',
    locator: `line ${n}`,
    excerpt: '',
    via: '',
});

function report(over: Partial<App.Data.ReportContentData> = {}): App.Data.ReportData {
    return {
        code: 'RP-001',
        status: 'draft',
        generated_by: 'lead',
        generated_at: '2026-12-01T10:00:00Z',
        approved_by: null,
        approved_at: null,
        version: 1,
        content: {
            incident_code: 'INC-0001',
            incident_title: 'Intrusion on app-01',
            incident_status: 'open',
            summary: 'Access through a stolen key.',
            banner: 'AMBER',
            ceiling: 'AMBER',
            findings: [
                statement({
                    code: 'FD-001',
                    text: 'The attacker logged on to app-01',
                    detail: 'Long narrative.',
                    confidence: 80,
                    footnotes: [1, 2],
                }),
                statement({
                    code: 'FD-002',
                    text: 'Data left through 198.51.100.7',
                    footnotes: [3],
                }),
            ],
            timeline: [],
            omitted,
            footnotes: [note(1), note(2), note(3)],
            summary_footnotes: [1, 2, 3],
            actions_taken: [],
            outstanding_actions: [],
            indicators: [],
            selection: null,
            ...over,
        },
    };
}

const html: App.Data.ReportHtmlData = {
    summary_html: '<p>Access through a stolen key.</p>',
    statements: [{ code: 'FD-001', detail_html: '<p>Long narrative.</p>' }],
};

const make = (r = report()) => mount(ReportDocument, { props: { report: r, html } });

describe('ReportDocument', () => {
    it('lists its sections and every Finding in a table of contents', () => {
        const toc = make().get('nav[aria-label="Contents"]');
        const links = toc.findAll('a').map((a) => [a.text(), a.attributes('href')]);
        expect(links).toEqual([
            ['Summary', '#report-summary'],
            ['Findings', '#report-findings'],
            ['FD-001 The attacker logged on to app-01', '#finding-FD-001'],
            ['FD-002 Data left through 198.51.100.7', '#finding-FD-002'],
            ['Timeline of accepted Events', '#report-timeline'],
            ['Footnotes', '#report-footnotes'],
        ]);
    });

    it('gives each Finding a heading with its code, statement and confidence', () => {
        const wrapper = make();
        const heading = wrapper.get('#finding-FD-001');
        expect(heading.element.tagName).toBe('H4');
        expect(heading.text()).toContain('FD-001');
        expect(heading.text()).toContain('The attacker logged on to app-01');
        expect(wrapper.get('[data-finding="FD-001"]').text()).toContain('Confidence 80');
        expect(wrapper.get('[data-finding="FD-002"]').text()).not.toContain('Confidence');
    });

    it('keeps a narrative collapsed until it is opened', async () => {
        const wrapper = make();
        const finding = wrapper.get('[data-finding="FD-001"]');
        expect(finding.text()).not.toContain('Long narrative.');
        await finding.get('button[aria-expanded="false"]').trigger('click');
        expect(wrapper.get('[data-finding="FD-001"]').text()).toContain('Long narrative.');
        expect(wrapper.find('[data-finding="FD-002"] button[aria-expanded]').exists()).toBe(false);
    });

    it('opens every narrative at once', async () => {
        const wrapper = make();
        await wrapper.get('button[data-narratives]').trigger('click');
        expect(wrapper.get('[data-finding="FD-001"]').text()).toContain('Long narrative.');
        expect(wrapper.get('button[data-narratives]').text()).toBe('Collapse narratives');
    });

    it('cites summary sources as runs, not one link per footnote', () => {
        const sources = make().get('[data-summary-sources]');
        expect(sources.findAll('a').map((a) => a.text())).toEqual(['1–3']);
    });

    it('lists Actions and Indicators only when the Report has them', () => {
        const action: App.Data.ReportActionData = {
            code: 'CA-001',
            name: 'Rotate the deploy key',
            description: '',
            status: 'done',
            targets: [],
            owner: null,
            due: null,
            done_at: '2026-12-01T09:00:00Z',
            confidence: null,
            footnotes: [1],
        };
        const titles = (r: App.Data.ReportData) =>
            make(r)
                .get('nav[aria-label="Contents"]')
                .findAll('a')
                .map((a) => a.text());
        expect(titles(report())).not.toContain('Actions taken');
        const wrapper = make(report({ actions_taken: [action] }));
        expect(titles(report({ actions_taken: [action] }))).toContain('Actions taken');
        expect(wrapper.get('#report-actions-taken').text()).toBe('Actions taken');
        expect(wrapper.text()).toContain('Rotate the deploy key');
    });
});
