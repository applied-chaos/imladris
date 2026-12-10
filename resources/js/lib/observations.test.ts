import { describe, expect, it } from 'vitest';
import { citationHref, observationTitle, occurredText, skewText } from './observations';

const time = {
    effective_earliest: '2026-10-14T02:14:07+00:00',
    effective_latest: '2026-10-14T02:14:07+00:00',
    skew: null,
} as App.Data.ObservationTimeData;

describe('observation helpers', () => {
    it('titles an Observation by summary, then class, then kind, and never shows withheld content', () => {
        const base = {
            summary: null,
            class_name: 'Authentication',
            kind: 'ocsf',
            content_withheld: false,
            purged: false,
        };
        expect(observationTitle({ ...base, summary: 'Door log' } as App.Data.ObservationData)).toBe(
            'Door log',
        );
        expect(observationTitle(base as App.Data.ObservationData)).toBe('Authentication');
        expect(
            observationTitle({
                ...base,
                class_name: null,
                kind: 'other',
            } as App.Data.ObservationData),
        ).toBe('other');
        expect(
            observationTitle({
                ...base,
                summary: 'secret',
                content_withheld: true,
            } as App.Data.ObservationData),
        ).not.toContain('secret');
        expect(
            observationTitle({ ...base, summary: null, purged: true } as App.Data.ObservationData),
        ).toBe('Content purged by an Administrator');
    });

    it('shows an exact time, an interval, a half-open interval and an unknown time', () => {
        expect(occurredText(time)).not.toContain(' to ');
        expect(
            occurredText({
                ...time,
                effective_latest: '2026-10-14T02:20:00+00:00',
            } as App.Data.ObservationTimeData),
        ).toContain(' to ');
        expect(
            occurredText({ ...time, effective_earliest: null } as App.Data.ObservationTimeData),
        ).toMatch(/^… to /);
        expect(
            occurredText({ ...time, effective_latest: null } as App.Data.ObservationTimeData),
        ).toMatch(/ to …$/);
        expect(
            occurredText({
                effective_earliest: null,
                effective_latest: null,
            } as App.Data.ObservationTimeData),
        ).toBe('Time unknown');
    });

    it('says what a skew correction did, and nothing when the time is as stored', () => {
        expect(skewText(time)).toBeNull();
        const skewed = {
            ...time,
            skew: { source: 'EVD-1', offset_seconds: -240, rationale: 'ran fast', partial: false },
        } as App.Data.ObservationTimeData;
        expect(skewText(skewed)).toBe('Skew corrected by 4 min earlier (EVD-1): ran fast');
        expect(skewText({ ...skewed, skew: { ...skewed.skew!, offset_seconds: 90 } })).toContain(
            '1.5 min later',
        );
        expect(skewText({ ...skewed, skew: { ...skewed.skew!, partial: true } })).toContain(
            'at one end only',
        );
    });

    it('links a citation to the cited range on the Evidence page', () => {
        expect(
            citationHref('INC-1', {
                evidence_reference: 'EVD-42',
                reference: 'lines:1-3',
            } as App.Data.ObservationCitationData),
        ).toBe('/incidents/INC-1/evidence/EVD-42?range=lines%3A1-3');
    });
});
