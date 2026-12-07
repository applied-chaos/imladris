import { describe, expect, it } from 'vitest';
import { omittedLines, splitTimeline } from './report';

const omitted = (over: Partial<App.Data.ReportOmittedData> = {}): App.Data.ReportOmittedData => ({
    findings_not_supported: 0,
    findings_refuted: 0,
    findings_unreviewed: 0,
    events_not_supported: 0,
    events_unreviewed: 0,
    above_ceiling: 0,
    citations_withheld: 0,
    excluded_by_selection: 0,
    actions_not_supported: 0,
    actions_abandoned: 0,
    actions_unreviewed: 0,
    indicators_not_supported: 0,
    indicators_unreviewed: 0,
    ...over,
});

describe('omittedLines', () => {
    it('is empty when nothing was left out', () => {
        expect(omittedLines(omitted())).toEqual([]);
    });

    it('names each reason and pluralises', () => {
        expect(
            omittedLines(
                omitted({
                    findings_not_supported: 2,
                    findings_unreviewed: 1,
                    above_ceiling: 1,
                    citations_withheld: 2,
                }),
            ),
        ).toEqual([
            '3 Findings left out: 2 unsupported, 1 proposed.',
            '1 statement above the ceiling.',
            '2 Citations withheld (Restricted Evidence or above the ceiling).',
        ]);
    });
});

describe('splitTimeline', () => {
    it('separates statements footnoted only to audit entries', () => {
        const statement = (code: string, footnotes: number[]): App.Data.ReportStatementData => ({
            code,
            text: code,
            title: code,
            context: '',
            category: null,
            detail: '',
            time: null,
            confidence: null,
            footnotes,
            actor_side: null,
            basis: null,
        });
        const note = (n: number, kind: string): App.Data.ReportFootnoteData => ({
            n,
            kind,
            reference: '',
            title: '',
            sha256: '',
            stance: '',
            locator: '',
            excerpt: '',
            via: '',
        });
        const content: App.Data.ReportContentData = {
            incident_code: 'INC-0001',
            incident_title: 'Test',
            incident_status: 'open',
            summary: '',
            banner: 'AMBER',
            ceiling: 'AMBER',
            findings: [],
            timeline: [statement('EVT-001', [1]), statement('EVT-002', [2])],
            omitted: omitted(),
            footnotes: [note(1, 'evidence'), note(2, 'audit')],
            summary_footnotes: [],
            actions_taken: [],
            outstanding_actions: [],
            indicators: [],
            selection: null,
        };

        const split = splitTimeline(content);

        expect(split.events.map((s) => s.code)).toEqual(['EVT-001']);
        expect(split.statusChanges.map((s) => s.code)).toEqual(['EVT-002']);
    });
});
