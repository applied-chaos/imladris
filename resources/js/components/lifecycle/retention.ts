/** What the Purge column shows: a purged Incident whose stored objects are still going is its own state. */
export type PurgeColumn = 'not_yet' | 'eligible' | 'removing' | 'purged';

export function purgeColumn(
    row: App.Data.ClosedIncidentData,
    tombstones: App.Data.TombstoneData[],
): PurgeColumn {
    if (row.purge !== 'purged') {
        return row.purge;
    }
    return tombstones.find((t) => t.code === row.code)?.bytes_removed === false
        ? 'removing'
        : 'purged';
}
