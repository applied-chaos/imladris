import { describe, expect, it } from 'vitest';
import { asOfValue, limitationLabels, publishedHref, reportsHref } from './reports';

describe('reports', () => {
    it('links the page, with an as-of time only when one is asked', () => {
        expect(reportsHref('INC-1')).toBe('/incidents/INC-1/reports');
        expect(reportsHref('INC-1', '')).toBe('/incidents/INC-1/reports');
        expect(reportsHref('INC-1', '2026-12-10T09:30:00Z')).toBe(
            '/incidents/INC-1/reports?as_of=2026-12-10T09%3A30%3A00Z',
        );
        expect(publishedHref('INC-1', 'RPT-3')).toBe('/incidents/INC-1/reports/RPT-3');
    });

    it('reads a typed UTC time, blank as now, and refuses nonsense', () => {
        expect(asOfValue('')).toBe('');
        expect(asOfValue('  ')).toBe('');
        expect(asOfValue('2026-12-10 09:30')).toBe('2026-12-10T09:30:00Z');
        expect(asOfValue('last tuesday')).toBeNull();
    });

    it('names every limitation', () => {
        expect(Object.keys(limitationLabels)).toEqual([
            'unreviewed',
            'disputed',
            'stale',
            'single_source',
        ]);
    });
});
