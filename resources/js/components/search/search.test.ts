import { describe, expect, it } from 'vitest';
import { groupHits, stepIndex } from './search';

const hit = (kind: App.Search.HitKind, code: string): App.Data.SearchHitData => ({
    kind,
    code,
    title: null,
    path: `/incidents/INC-0001/${code}`,
});

describe('search helpers', () => {
    it('groups hits by kind keeping order', () => {
        const groups = groupHits([
            hit('finding', 'FD-001'),
            hit('observation', 'HO-001'),
            hit('finding', 'FD-002'),
        ]);
        expect(groups.map((g) => [g.label, g.hits.length])).toEqual([
            ['Finding', 2],
            ['Observation', 1],
        ]);
    });

    it('steps with wrap', () => {
        expect(stepIndex(-1, 3, 1)).toBe(0);
        expect(stepIndex(-1, 3, -1)).toBe(2);
        expect(stepIndex(2, 3, 1)).toBe(0);
        expect(stepIndex(0, 0, 1)).toBe(-1);
    });
});
