import { onMounted, type Ref } from 'vue';
import { usePolling } from '@/lib/polling';
import { type ExportRow, isSettled, replaceRow } from './rows';

/**
 * Re-reads every unsettled export job until all have succeeded or failed. Call `start()` again after adding a row.
 * A failed read stops the poll and shows in `failed` rather than retrying silently.
 */
export function useJobPolling(
    rows: Ref<ExportRow[]>,
    onSettled?: (row: ExportRow) => void,
    everyMs = 1500,
) {
    const polling = usePolling(
        async () => {
            const pending = rows.value.filter((row) => !isSettled(row.status));
            const fresh = await Promise.all(pending.map((row) => row.refresh()));
            for (const next of fresh) {
                replaceRow(rows.value, next);
                if (isSettled(next.status)) {
                    onSettled?.(next);
                }
            }
            return rows.value.every((row) => isSettled(row.status));
        },
        { intervalMs: everyMs, maxTries: 400 },
    );

    onMounted(() => {
        if (rows.value.some((row) => !isSettled(row.status))) {
            polling.start();
        }
    });
    return polling;
}
