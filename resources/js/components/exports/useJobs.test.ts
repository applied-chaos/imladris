import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, ref } from 'vue';
import type { ExportRow } from './rows';
import { useJobPolling } from './useJobs';

function row(key: string, status: ExportRow['status'], refresh: ExportRow['refresh']): ExportRow {
    return {
        key,
        type: 'stix',
        label: 'STIX',
        sub: '',
        by: 'x',
        at: '',
        ceiling: null,
        status,
        objects: null,
        leftOut: null,
        withheld: null,
        sha256: null,
        error: null,
        url: '',
        refresh,
    };
}

function setup(rows: ExportRow[], onSettled?: (r: ExportRow) => void) {
    const list = ref(rows);
    let api!: ReturnType<typeof useJobPolling>;
    mount(
        defineComponent({
            setup() {
                api = useJobPolling(list, onSettled, 10);
                return () => null;
            },
        }),
    );
    return { list, api };
}

describe('useJobPolling', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('refreshes unsettled rows until they settle and reports each once', async () => {
        const settled = vi.fn();
        const done = row('stix:1', 'succeeded', async () => {
            throw new Error('settled rows are not read');
        });
        const finished = row('stix:2', 'succeeded', async () => done);
        const running = row('stix:2', 'running', async () => finished);
        const refresh = vi.fn().mockResolvedValue(running);
        const { list } = setup([done, row('stix:2', 'queued', refresh)], settled);
        await vi.advanceTimersByTimeAsync(100);
        expect(list.value[1]?.status).toBe('succeeded');
        expect(settled).toHaveBeenCalledTimes(1);
    });

    it('surfaces a failed read', async () => {
        const { api } = setup([row('stix:3', 'queued', () => Promise.reject(new Error('503')))]);
        await vi.advanceTimersByTimeAsync(100);
        expect(api.failed.value).toBe('503');
    });
});
