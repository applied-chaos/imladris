import { describe, expect, it } from 'vitest';
import { citationHref, observationTitle, occurredText } from './observations';

const time = {
    earliest: '2026-10-14T02:14:07+00:00',
    latest: '2026-10-14T02:14:07+00:00',
} as App.Data.ObservationTimeData;

describe('observation helpers', () => {
    it('titles an Observation by summary, then class, then kind, and never shows withheld content', () => {
        const base = {
            summary: null,
            class_name: 'Authentication',
            kind: 'ocsf',
            content_withheld: false,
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
    });

    it('shows an exact time, an interval, a half-open interval and an unknown time', () => {
        expect(occurredText(time)).not.toContain(' to ');
        expect(
            occurredText({
                ...time,
                latest: '2026-10-14T02:20:00+00:00',
            } as App.Data.ObservationTimeData),
        ).toContain(' to ');
        expect(occurredText({ ...time, earliest: null } as App.Data.ObservationTimeData)).toMatch(
            /^… to /,
        );
        expect(occurredText({ ...time, latest: null } as App.Data.ObservationTimeData)).toMatch(
            / to …$/,
        );
        expect(occurredText({ earliest: null, latest: null } as App.Data.ObservationTimeData)).toBe(
            'Time unknown',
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
