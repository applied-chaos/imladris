import { describe, expect, it } from 'vitest';
import { formatBytes, purgeColumn } from './retention';

describe('formatBytes', () => {
    it('uses binary units with one decimal under 100', () => {
        expect(formatBytes(0)).toBe('0 B');
        expect(formatBytes(1_395_864_371)).toBe('1.3 GB');
        expect(formatBytes(4.2 * 1024 ** 3)).toBe('4.2 GB');
        expect(formatBytes(512 * 1024 ** 2)).toBe('512 MB');
    });
});

describe('purgeColumn', () => {
    const row = (purge: App.Data.ClosedIncidentData['purge']) =>
        ({ code: 'INC-0001', purge }) as App.Data.ClosedIncidentData;
    const tomb = (bytes_removed: boolean) => [
        { code: 'INC-0001', bytes_removed } as App.Data.TombstoneData,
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
