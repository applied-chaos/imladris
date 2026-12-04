import { afterEach, describe, expect, it, vi } from 'vitest';
import { countsOf, type ExportRow, replaceRow, reportRow, stixRow } from './rows';

const stix: App.Data.StixExportData = {
    id: 'a1',
    status: 'queued',
    ceiling: 'AMBER',
    name_individuals: false,
    object_count: null,
    omitted_above_ceiling: null,
    citations_withheld: null,
    sha256: null,
    size_bytes: null,
    error: null,
    exported_by: 'm.arden',
    requested_at: '2026-12-03T08:00:00Z',
    finished_at: null,
    version: 1,
};

afterEach(() => vi.unstubAllGlobals());

describe('export rows', () => {
    it('refreshes itself from its own URL as the same typed row', async () => {
        const fetched = vi.fn().mockResolvedValue({
            ok: true,
            text: async () => JSON.stringify({ ...stix, status: 'succeeded', object_count: 12 }),
        });
        vi.stubGlobal('fetch', fetched);
        const next = await stixRow('INC-0001', stix).refresh();
        expect(fetched.mock.calls[0]?.[0]).toBe('/api/incidents/INC-0001/stix-exports/a1');
        expect(next.status).toBe('succeeded');
        expect(next.objects).toBe('12');
    });

    it('replaces a row by key and ignores one that is no longer listed', () => {
        const rows: ExportRow[] = [
            stixRow('INC-0001', stix),
            stixRow('INC-0001', { ...stix, id: 'a2' }),
        ];
        replaceRow(rows, { ...(rows[0] as ExportRow), status: 'running' });
        expect(rows.map((r) => r.status)).toEqual(['running', 'queued']);
        replaceRow(rows, { ...(rows[0] as ExportRow), key: 'stix:gone', status: 'failed' });
        expect(rows).toHaveLength(2);
        expect(rows[1]?.status).toBe('queued');
    });

    it('counts per type', () => {
        const rows = [
            stixRow('INC-0001', stix),
            reportRow('INC-0001', {
                id: 'r',
                report: 'RP-001',
                format: 'pdf',
                status: 'queued',
                sha256: null,
                size_bytes: null,
                error: null,
                exported_by: 'x',
                requested_at: '2026-12-03T08:00:00Z',
                ceiling: 'AMBER',
                omitted_above_ceiling: 2,
                citations_withheld: 1,
                finished_at: null,
                version: 1,
            }),
        ];
        expect(countsOf(rows)).toEqual({ stix: 1, bundle: 0, timeline: 0, report: 1 });
    });
});
