import { describe, expect, it } from 'vitest';
import { retentionEnds, yearsLabel } from './status';

describe('retentionEnds', () => {
    it('adds whole years', () => {
        expect(retentionEnds(new Date('2026-12-03T10:00:00Z'), 2)).toBe('2028-12-03');
    });

    it('clamps 29 February to the last day of February', () => {
        expect(retentionEnds(new Date('2028-02-29T10:00:00Z'), 1)).toBe('2029-02-28');
    });
});

describe('yearsLabel', () => {
    it('is singular for one', () => {
        expect(yearsLabel(1)).toBe('1 year');
        expect(yearsLabel(5)).toBe('5 years');
    });
});
