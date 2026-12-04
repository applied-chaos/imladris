/** Live awareness of an Incident (ADR 0016): audit-entry pings, catch-up by sequence, a count of changes not yet shown. */
import { type ComputedRef, computed, type InjectionKey, ref, shallowRef } from 'vue';

/** The broadcast payload: never content, only that something changed. */
export interface LiveEntry {
    record_type: string;
    code: string | null;
    action: string;
    sequence: number;
}

export type Connection = 'connecting' | 'live' | 'offline';

export interface Transport {
    /** Subscribe to an Incident's pings; returns the unsubscribe function. */
    subscribe(
        code: string,
        handlers: { entry: (entry: LiveEntry) => void; state: (state: Connection) => void },
    ): () => void;
}

export interface Backfill {
    /** Entries newer than `after`, ascending (`GET /api/incidents/{code}/audit?after=N`). */
    after(code: string, after: number): Promise<LiveEntry[]>;
    /** The newest sequence now, the baseline for "since you opened this page". */
    latest(code: string): Promise<number>;
    /** Proposed claims, for the Review queue count. */
    review(code: string): Promise<number>;
}

const REVIEW_DEBOUNCE_MS = 750;

export class LiveFeed {
    readonly pending = ref<LiveEntry[]>([]);
    readonly connection = ref<Connection>('connecting');
    /** Set when a ping may have changed the queue; null until the first answer, so the layout keeps its prop. */
    readonly review = shallowRef<number | null>(null);
    readonly count: ComputedRef<number> = computed(() => this.pending.value.length);

    private seen = 0;
    private stop: (() => void) | null = null;
    private reviewTimer: ReturnType<typeof setTimeout> | undefined;
    private everLive = false;
    private stopped = false;

    constructor(
        public code: string,
        private readonly transport: Transport,
        private readonly backfill: Backfill,
    ) {}

    async start(): Promise<void> {
        this.stopped = false;
        this.stop = this.transport.subscribe(this.code, {
            entry: (entry) => this.receive(entry),
            state: (state) => void this.onState(state),
        });
        try {
            this.seen = Math.max(this.seen, await this.backfill.latest(this.code));
        } catch {
            // Without a baseline the first ping sets it; changes before it are missed, not invented.
        }
    }

    /** The layout outlives an Incident switch: drop everything of the old Incident and follow the new one. */
    async retarget(code: string): Promise<void> {
        this.close();
        this.code = code;
        this.seen = 0;
        this.everLive = false;
        this.connection.value = 'connecting';
        this.acknowledge();
        await this.start();
    }

    close(): void {
        this.stopped = true;
        this.stop?.();
        this.stop = null;
        clearTimeout(this.reviewTimer);
    }

    /** Add a ping or catch-up entry once; ordering is by sequence because delivery order is not guaranteed. */
    receive(entry: LiveEntry): void {
        if (
            this.pending.value.some((e) => e.sequence === entry.sequence) ||
            entry.sequence <= this.seen
        ) {
            return;
        }
        this.pending.value = [...this.pending.value, entry].sort((a, b) => a.sequence - b.sequence);
        this.scheduleReview();
    }

    /** The page now shows current data (a reload finished): forget what was pending. */
    acknowledge(): void {
        const top = this.pending.value[this.pending.value.length - 1];
        if (top !== undefined) {
            this.seen = Math.max(this.seen, top.sequence);
        }
        this.pending.value = [];
        this.review.value = null;
    }

    private async onState(state: Connection): Promise<void> {
        const wasOffline =
            this.connection.value === 'offline' || (this.everLive && state === 'live');
        this.connection.value = state;
        if (state !== 'live') {
            return;
        }
        this.everLive = true;
        if (wasOffline || this.seen > 0) {
            await this.catchUp();
        }
    }

    private async catchUp(): Promise<void> {
        const from = Math.max(
            this.seen,
            this.pending.value[this.pending.value.length - 1]?.sequence ?? 0,
        );
        try {
            for (const entry of await this.backfill.after(this.code, from)) {
                this.receive(entry);
            }
        } catch {
            this.connection.value = 'offline';
        }
    }

    private scheduleReview(): void {
        clearTimeout(this.reviewTimer);
        this.reviewTimer = setTimeout(async () => {
            try {
                const proposed = await this.backfill.review(this.code);
                if (!this.stopped) {
                    this.review.value = proposed;
                }
            } catch {
                // The next ping retries; the layout keeps the last known count.
            }
        }, REVIEW_DEBOUNCE_MS);
    }
}

/** "5 changes since you opened this page: FD-014 created, EV-023 updated, ..." */
export function summarise(entries: LiveEntry[], limit = 5): string {
    const n = entries.length;
    const head = `${n} ${n === 1 ? 'change' : 'changes'} since you opened this page`;
    const named = entries.filter((e) => e.code !== null).slice(0, limit);
    if (named.length === 0) {
        return head;
    }
    const list = named.map((e) => `${e.code} ${e.action}`).join(', ');
    return `${head}: ${list}${n > named.length ? ', and more' : ''}`;
}

export const liveKey: InjectionKey<LiveFeed> = Symbol('live-feed');
