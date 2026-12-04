import { onBeforeUnmount, onMounted, type Ref } from 'vue';
import { api } from '@/lib/api';
import { type ExportRow, isSettled } from './rows';

/** Re-reads every unsettled export job until it succeeds or fails; `merge` receives the fresh job. */
export function useJobPolling(
    rows: Ref<ExportRow[]>,
    merge: (row: ExportRow, job: unknown) => void,
    everyMs = 1500,
): void {
    let timer: ReturnType<typeof setInterval> | undefined;

    async function tick(): Promise<void> {
        await Promise.all(
            rows.value
                .filter((row) => !isSettled(row.status))
                .map(async (row) => {
                    try {
                        merge(row, await api.get<unknown>(row.url));
                    } catch {
                        // The next tick tries again.
                    }
                }),
        );
    }

    onMounted(() => {
        timer = setInterval(() => void tick(), everyMs);
    });
    onBeforeUnmount(() => clearInterval(timer));
}
