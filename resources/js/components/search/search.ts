import { humanise } from '@/lib/format';

export interface HitGroup {
    kind: App.Search.HitKind;
    label: string;
    hits: App.Data.SearchHitData[];
}

/** Hits grouped by kind in the order the server returned them; the server already caps each kind. */
export function groupHits(hits: App.Data.SearchHitData[]): HitGroup[] {
    const groups = new Map<App.Search.HitKind, HitGroup>();
    for (const hit of hits) {
        const group = groups.get(hit.kind) ?? {
            kind: hit.kind,
            label: humanise(hit.kind),
            hits: [],
        };
        group.hits.push(hit);
        groups.set(hit.kind, group);
    }
    return [...groups.values()];
}

/** Keyboard step through `count` results, wrapping; -1 is "nothing highlighted". */
export function stepIndex(current: number, count: number, step: 1 | -1): number {
    if (count === 0) {
        return -1;
    }
    if (current === -1) {
        return step === 1 ? 0 : count - 1;
    }
    return (current + step + count) % count;
}
