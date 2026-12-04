import { describe, expect, it } from 'vitest';
import { compare, differing, reapply, show } from './conflict';

const fields = [
    { key: 'statement', label: 'Statement' },
    { key: 'confidence', label: 'Confidence' },
    { key: 'narrative', label: 'Narrative' },
    { key: 'title', label: 'Title' },
] as const;
const base = { statement: 'a', confidence: 60, narrative: 'n', title: 't' };

describe('compare and reapply', () => {
    const mine = { statement: 'a+me', confidence: 75, narrative: 'n', title: 't' };
    const current = { statement: 'a+them', confidence: 60, narrative: 'n+them', title: 't' };
    const rows = compare([...fields], base, mine, current);

    it('classifies each field', () => {
        expect(rows.map((r) => r.status)).toEqual(['both', 'mine', 'theirs', 'same']);
        expect(differing(rows)).toHaveLength(3);
    });

    it('keeps your changes and takes theirs elsewhere', () => {
        expect(reapply(rows)).toEqual({
            statement: 'a+me',
            confidence: 75,
            narrative: 'n+them',
            title: 't',
        });
    });

    it('treats an identical change by both as no conflict', () => {
        const same = compare(
            [...fields],
            base,
            { ...base, confidence: 80 },
            { ...base, confidence: 80 },
        );
        expect(same[1]?.status).toBe('theirs');
        expect(reapply(same).confidence).toBe(80);
    });
});

describe('list values', () => {
    const fields = [{ key: 'tags', label: 'Tags' }];
    const tagField = { field: { key: 'tags', label: 'Tags' } };

    it('compares lists by content and merges a changed list over an untouched one', () => {
        const rows = compare(fields, { tags: ['a'] }, { tags: ['a', 'b'] }, { tags: ['a'] });
        expect(rows[0]?.status).toBe('mine');
        expect(reapply(rows)).toEqual({ tags: ['a', 'b'] });
        expect(
            differing(compare(fields, { tags: ['a'] }, { tags: ['a'] }, { tags: ['a'] })),
        ).toHaveLength(0);
    });

    it('prints a list joined', () => {
        expect(show(tagField, ['x', 'y'])).toBe('x, y');
        expect(show(tagField, [])).toBe('–');
    });
});
