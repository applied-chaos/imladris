import { describe, expect, it } from 'vitest';
import {
    cvssRangeError,
    filterParams,
    filtersActive,
    type NvdRun,
    noFilters,
    runInFlight,
} from './nvd';

const run = (status: NvdRun['status']): NvdRun => ({
    id: '1',
    status,
    started_at: '2026-12-05T00:00:00Z',
    finished_at: null,
    message: null,
});

describe('filterParams', () => {
    it('sends nothing for the defaults', () => {
        expect(filterParams(noFilters)).toEqual({});
        expect(filtersActive(noFilters)).toBe(false);
    });

    it('maps every filter to the API names', () => {
        expect(
            filterParams({ cvssMin: '7', cvssMax: ' 9.5 ', kev: 'yes', vulnStatus: ' Analyzed ' }),
        ).toEqual({
            cvss_min: '7',
            cvss_max: '9.5',
            kev: 'true',
            vuln_status: 'Analyzed',
        });
        expect(filterParams({ ...noFilters, kev: 'no' })).toEqual({ kev: 'false' });
    });

    it('drops a half-typed score', () => {
        expect(filterParams({ ...noFilters, cvssMin: '7.', cvssMax: 'x' })).toEqual({
            cvss_min: '7.',
        });
        expect(filterParams({ ...noFilters, cvssMin: '-' })).toEqual({});
    });
});

describe('cvssRangeError', () => {
    it('accepts a sane range and refuses the rest', () => {
        expect(cvssRangeError({ ...noFilters, cvssMin: '4', cvssMax: '9' })).toBeNull();
        expect(cvssRangeError({ ...noFilters, cvssMin: '9', cvssMax: '4' })).toMatch(/above/);
        expect(cvssRangeError({ ...noFilters, cvssMax: '11' })).toMatch(/0 to 10/);
    });
});

describe('runInFlight', () => {
    it('is true only while queued or running', () => {
        expect(runInFlight(null)).toBe(false);
        expect(runInFlight(run('queued'))).toBe(true);
        expect(runInFlight(run('running'))).toBe(true);
        expect(runInFlight(run('succeeded'))).toBe(false);
        expect(runInFlight(run('failed'))).toBe(false);
    });
});
