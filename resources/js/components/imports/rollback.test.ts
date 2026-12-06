import { describe, expect, it } from 'vitest';
import { canConfirm, countsLine } from './rollback';

const dependent = (
    blockers: App.Data.ImportDependentData[],
): App.Data.DependentRollbackPreviewData => ({ code: 'IM-001', imports: [], total: 0, blockers });
const blocker: App.Data.ImportDependentData = {
    claim: 'RL-001',
    kind: 'relationship',
    author: 'alice',
    author_kind: 'human',
    cites: 'HO-001',
    effect: 'blocks the rollback',
};

describe('countsLine', () => {
    it('lists each type with its count in plain words', () => {
        expect(countsLine({ observation: 3, clock_skew: 1 })).toBe('3 observations, 1 clock skew');
        expect(countsLine({})).toBe('nothing');
    });
});

describe('canConfirm', () => {
    it('needs the typed code, a loaded preview and no blockers', () => {
        const single: App.Data.RollbackPreviewData = {
            code: 'IM-001',
            counts: {},
            total: 0,
            dependents: [blocker],
        };
        expect(canConfirm('IM-001', 'IM-001', single, false)).toBe(true);
        expect(canConfirm('IM-01', 'IM-001', single, false)).toBe(false);
        expect(canConfirm('IM-001', 'IM-001', null, false)).toBe(false);
        expect(canConfirm('IM-001', 'IM-001', single, true)).toBe(false);
        expect(canConfirm('IM-001', 'IM-001', dependent([]), false)).toBe(true);
        expect(canConfirm('IM-001', 'IM-001', dependent([blocker]), false)).toBe(false);
    });
});
