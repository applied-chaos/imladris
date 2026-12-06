import { describe, expect, it } from 'vitest';
import { commitDraft, hasOpenQuote, parseFilter, serialiseFilter } from './filter';

describe('filter grammar', () => {
    it('splits text and field terms', () => {
        const p = parseFilter('web01 -author:bob kind:host "two words" -x');
        expect(p.text).toEqual(['web01', 'two words', '-x']);
        expect(p.terms).toEqual([
            { field: 'author', value: 'bob', negated: true, quoted: false },
            { field: 'kind', value: 'host', negated: false, quoted: false },
        ]);
    });

    it('keeps comparators and ranges inside the value', () => {
        const p = parseFilter('updated:>=2026-01-01 events:1..5');
        expect(p.terms.map((t) => t.value)).toEqual(['>=2026-01-01', '1..5']);
    });

    it('reads quoted values with escapes', () => {
        const p = parseFilter('author:"jane smith" name:"a \\"b\\""');
        expect(p.terms.map((t) => t.value)).toEqual(['jane smith', 'a "b"']);
    });

    it('round-trips and quotes values with spaces', () => {
        for (const s of [
            'kind:host -author:bob web01',
            'author:"jane smith" "two words"',
            'updated:>=2026-01-01',
            'a:"" ',
            'name:"a \\"b\\""',
        ]) {
            const once = serialiseFilter(parseFilter(s));
            expect(serialiseFilter(parseFilter(once))).toBe(once);
        }
        expect(serialiseFilter(parseFilter('author:"jane smith"'))).toBe('author:"jane smith"');
        expect(serialiseFilter(parseFilter('x:">5"'))).toBe('x:">5"');
    });

    it('detects an open quote', () => {
        expect(hasOpenQuote('author:"jane')).toBe(true);
        expect(hasOpenQuote('author:"jane smith"')).toBe(false);
    });

    it('commits terms to chips and leaves free text', () => {
        expect(commitDraft([], 'web kind:host ')).toEqual({
            terms: [{ field: 'kind', value: 'host', negated: false, quoted: false }],
            draft: 'web',
        });
    });
});
