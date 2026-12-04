import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    type Backfill,
    type Connection,
    type LiveEntry,
    LiveFeed,
    summarise,
    type Transport,
} from './live';

const entry = (sequence: number, code: string | null = `FD-${sequence}`): LiveEntry => ({
    record_type: 'findings',
    code,
    action: 'created',
    sequence,
});

function harness(latest = 10, review = 4) {
    let handlers: { entry: (e: LiveEntry) => void; state: (s: Connection) => void } | undefined;
    const unsubscribe = vi.fn();
    const transport: Transport = {
        subscribe: (_code, h) => {
            handlers = h;
            return unsubscribe;
        },
    };
    const backfill: Backfill = {
        latest: vi.fn(async () => latest),
        after: vi.fn(async (_c: string, after: number) => [entry(after + 1)]),
        review: vi.fn(async () => review),
    };
    const feed = new LiveFeed('INC-0001', transport, backfill);
    return {
        feed,
        backfill,
        unsubscribe,
        emit: (e: LiveEntry) => handlers?.entry(e),
        state: (s: Connection) => handlers?.state(s),
    };
}

beforeEach(() => vi.useFakeTimers());
afterEach(() => vi.useRealTimers());

describe('LiveFeed', () => {
    it('ignores pings at or below the baseline and duplicates, and orders by sequence', async () => {
        const h = harness();
        await h.feed.start();
        h.emit(entry(10));
        h.emit(entry(13));
        h.emit(entry(12));
        h.emit(entry(12));
        expect(h.feed.pending.value.map((e) => e.sequence)).toEqual([12, 13]);
        expect(h.feed.count.value).toBe(2);
    });

    it('acknowledge clears pending and raises the baseline', async () => {
        const h = harness();
        await h.feed.start();
        h.emit(entry(11));
        h.feed.acknowledge();
        h.emit(entry(11));
        expect(h.feed.pending.value).toEqual([]);
    });

    it('catches up by sequence when the connection returns', async () => {
        const h = harness();
        await h.feed.start();
        h.state('live');
        await vi.advanceTimersByTimeAsync(0);
        h.state('offline');
        h.state('live');
        await vi.advanceTimersByTimeAsync(0);
        expect(h.backfill.after).toHaveBeenLastCalledWith('INC-0001', 11);
        expect(h.feed.pending.value.map((e) => e.sequence)).toEqual([11, 12]);
    });

    it('refreshes the Review count once after a burst of pings', async () => {
        const h = harness(10, 7);
        await h.feed.start();
        h.emit(entry(11));
        h.emit(entry(12));
        await vi.advanceTimersByTimeAsync(800);
        expect(h.backfill.review).toHaveBeenCalledTimes(1);
        expect(h.feed.review.value).toBe(7);
    });

    it('unsubscribes on close', async () => {
        const h = harness();
        await h.feed.start();
        h.feed.close();
        expect(h.unsubscribe).toHaveBeenCalled();
    });
});

describe('summarise', () => {
    it('names up to five codes', () => {
        const text = summarise([1, 2, 3, 4, 5, 6].map((n) => entry(n)));
        expect(text).toBe(
            '6 changes since you opened this page: FD-1 created, FD-2 created, FD-3 created, FD-4 created, FD-5 created, and more',
        );
        expect(summarise([entry(1, null)])).toBe('1 change since you opened this page');
    });
});
