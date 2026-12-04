import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { usePolling } from './polling';

function harness(tick: () => Promise<boolean>, maxTries?: number) {
    let api!: ReturnType<typeof usePolling>;
    const wrapper = mount(
        defineComponent({
            setup() {
                api = usePolling(tick, {
                    intervalMs: 10,
                    ...(maxTries === undefined ? {} : { maxTries }),
                });
                return () => null;
            },
        }),
    );
    return { api, wrapper };
}

describe('usePolling', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('stops once the tick says done', async () => {
        const tick = vi.fn().mockResolvedValueOnce(false).mockResolvedValueOnce(true);
        const { api } = harness(tick);
        api.start();
        await vi.advanceTimersByTimeAsync(100);
        expect(tick).toHaveBeenCalledTimes(2);
        expect(api.running.value).toBe(false);
    });

    it('gives up after maxTries and says so', async () => {
        const tick = vi.fn().mockResolvedValue(false);
        const { api } = harness(tick, 3);
        api.start();
        await vi.advanceTimersByTimeAsync(500);
        expect(tick).toHaveBeenCalledTimes(3);
        expect(api.failed.value).toContain('Gave up');
    });

    it('reports a failing tick instead of retrying forever', async () => {
        const { api } = harness(() => Promise.reject(new Error('boom')));
        api.start();
        await vi.advanceTimersByTimeAsync(100);
        expect(api.failed.value).toBe('boom');
        expect(api.running.value).toBe(false);
    });
});
