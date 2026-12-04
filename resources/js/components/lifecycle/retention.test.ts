import { describe, expect, it } from 'vitest';
import { purgeColumn } from './retention';

describe('purgeColumn', () => {
    const row = (purge: App.Data.ClosedIncidentData['purge']): App.Data.ClosedIncidentData => ({
        code: 'INC-0001',
        title: 'Test',
        closed_at: '2026-01-01T00:00:00Z',
        set_by: 'lead',
        years: 2,
        expires_at: '2028-01-01T00:00:00Z',
        purge,
        version: 1,
        evidence_bytes: 0,
    });
    const tomb = (bytes_removed: boolean): App.Data.TombstoneData[] => [
        {
            code: 'INC-0001',
            title: 'Test',
            opened_at: '2026-01-01T00:00:00Z',
            closed_at: '2026-01-01T00:00:00Z',
            purged_at: '2028-01-02T00:00:00Z',
            purged_by: 'admin',
            retention_years: 2,
            retention_set_by: 'lead',
            expires_at: '2028-01-01T00:00:00Z',
            manifest: [],
            manifest_sha256: '',
            bytes_removed,
        },
    ];

    it('passes live states through', () => {
        expect(purgeColumn(row('eligible'), [])).toBe('eligible');
        expect(purgeColumn(row('not_yet'), [])).toBe('not_yet');
    });

    it('splits purged by whether objects remain', () => {
        expect(purgeColumn(row('purged'), tomb(false))).toBe('removing');
        expect(purgeColumn(row('purged'), tomb(true))).toBe('purged');
    });
});
