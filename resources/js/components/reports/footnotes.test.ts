import { describe, expect, it } from 'vitest';
import { footnoteRuns } from './footnotes';

describe('footnoteRuns', () => {
    it('joins consecutive footnote numbers into runs', () => {
        expect(footnoteRuns([1, 2, 3, 7, 9, 10])).toEqual([
            { first: 1, last: 3 },
            { first: 7, last: 7 },
            { first: 9, last: 10 },
        ]);
    });

    it('sorts and drops repeats first', () => {
        expect(footnoteRuns([5, 4, 4, 1])).toEqual([
            { first: 1, last: 1 },
            { first: 4, last: 5 },
        ]);
    });

    it('is empty for no footnotes', () => {
        expect(footnoteRuns([])).toEqual([]);
    });
});
