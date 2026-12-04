import { describe, expect, it } from 'vitest';
import { compare, differing, reapply } from './conflict';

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
