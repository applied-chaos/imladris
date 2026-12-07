import { describe, expect, it } from 'vitest';
import { hasOpenQuote, parseFilter, serialiseFilter, termValue, withTerm } from './filter';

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
});

describe('observation filter chips', () => {
    it('round-trips every new field form through the string', () => {
        const forms = [
            'kind:host,ip_address',
            'attr:os~windows',
            'ip:10.0.0.0/8',
            'verdict:none',
            'related:HO-001/uses',
            'on:HO-003',
            'seen:>=2026-01-01',
            'seen:2026-01-01..2026-02-01',
            'merged:only',
            'cve:CVE-2024-1234',
            'cvss:>=7',
            'kev:yes',
        ];
        for (const form of forms) {
            const terms = [
                {
                    field: form.split(':')[0] ?? '',
                    value: form.slice(form.indexOf(':') + 1),
                    negated: false,
                    quoted: false,
                },
            ];
            const out = serialiseFilter({ text: [], terms });
            expect(parseFilter(out).terms).toEqual(terms);
        }
    });

    it('quotes a value with spaces', () => {
        const terms = [
            { field: 'attr', value: 'os=windows server', negated: false, quoted: false },
        ];
        expect(serialiseFilter({ text: [], terms })).toBe('attr:"os=windows server"');
    });
});

describe('single-valued terms', () => {
    it('reads and replaces one field, keeping the rest', () => {
        expect(termValue('tag:key support:refuted web', 'support')).toBe('refuted');
        expect(termValue('-support:refuted', 'support')).toBeNull();
        expect(withTerm('tag:key support:refuted web', 'support', 'cycle')).toBe(
            'tag:key support:cycle web',
        );
        expect(withTerm('support:refuted web', 'support', null)).toBe('web');
        expect(withTerm('', 'support', 'supported')).toBe('support:supported');
    });
});
