import { describe, expect, it } from 'vitest';
import { purgeColumn } from './retention';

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
