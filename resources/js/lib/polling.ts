import { onBeforeUnmount, ref } from 'vue';

export interface PollingOptions {
    intervalMs?: number;
    /** Stops after this many ticks even when `tick` never says done. */
    maxTries?: number;
}

/**
 * Calls `tick` until it answers true, throws, or `maxTries` runs out. `failed` is set with the error message
 * so the page can show it instead of polling in silence. Stopped on unmount.
 */
export function usePolling(tick: () => Promise<boolean>, options: PollingOptions = {}) {
    const { intervalMs = 2000, maxTries = 60 } = options;
    const running = ref(false);
    const failed = ref<string | null>(null);
    let timer: ReturnType<typeof setTimeout> | null = null;
    let tries = 0;

    function stop(): void {
        running.value = false;
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    async function run(): Promise<void> {
        if (!running.value) {
            return;
        }
        tries += 1;
        try {
            if (await tick()) {
                stop();
                return;
            }
        } catch (error) {
            failed.value = error instanceof Error ? error.message : String(error);
            stop();
            return;
        }
        if (tries >= maxTries) {
            failed.value = 'Gave up waiting; reload to check again.';
            stop();
            return;
        }
        timer = setTimeout(() => void run(), intervalMs);
    }

    function start(): void {
        stop();
        tries = 0;
        failed.value = null;
        running.value = true;
        void run();
    }

    onBeforeUnmount(stop);
    return { start, stop, running, failed };
}
