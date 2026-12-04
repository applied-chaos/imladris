/** `1.3 GB` in the mockup's style: decimal point only under 10, binary units. */
export function formatBytes(bytes: number): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit += 1;
    }
    const text = unit === 0 || value >= 100 ? Math.round(value).toString() : value.toFixed(1);
    return `${text} ${units[unit]}`;
}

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
