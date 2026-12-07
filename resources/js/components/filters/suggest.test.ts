import { describe, expect, it } from 'vitest';
import { accept, suggest, tokenAt } from './suggest';

const fields: App.Data.FilterFieldData[] = [
    { name: 'state', values: ['proposed', 'accepted', 'rejected'], hint: '', compares: false },
    { name: 'status', values: ['registered', 'pending', 'failed'], hint: '', compares: false },
    {
        name: 'tlp',
        values: ['clear', 'green', 'amber', 'amber+strict', 'red'],
        hint: '>=amber',
        compares: true,
    },
    { name: 'created', values: [], hint: '2026-01-31', compares: true },
    { name: 'tag', values: ['key', 'c2'], hint: 'key', compares: false },
];

describe('tokenAt', () => {
    it('finds the word around the caret and keeps a quoted value whole', () => {
        expect(tokenAt('beacon sta', 10)).toEqual({ start: 7, end: 10, text: 'sta' });
        expect(tokenAt('tag:"a b" st', 12)).toEqual({ start: 10, end: 12, text: 'st' });
        expect(tokenAt('sta beacon', 2)).toEqual({ start: 0, end: 3, text: 'sta' });
        expect(tokenAt('', 0)).toEqual({ start: 0, end: 0, text: '' });
    });
});

describe('suggest', () => {
    it('offers field names by prefix with their values or hint', () => {
        const s = suggest(fields, 'sta');
        expect(s.map((x) => x.label)).toEqual(['state:', 'status:']);
        expect(s[0]).toMatchObject({
            insert: 'state:',
            complete: false,
            detail: 'proposed, accepted, rejected',
        });
        expect(suggest(fields, 'cre')[0]?.detail).toBe('2026-01-31');
        expect(suggest(fields, '').length).toBe(fields.length);
    });

    it('keeps a leading minus on field and value', () => {
        expect(suggest(fields, '-sta')[0]?.insert).toBe('-state:');
        expect(suggest(fields, '-state:rej')[0]?.insert).toBe('-state:rejected');
        expect(suggest(fields, '-')).toEqual([]);
    });

    it('offers values for field:partial, prefix matches first, then substrings', () => {
        expect(suggest(fields, 'state:').map((x) => x.label)).toEqual([
            'proposed',
            'accepted',
            'rejected',
        ]);
        expect(suggest(fields, 'tlp:am').map((x) => x.label)).toEqual(['amber', 'amber+strict']);
        expect(suggest(fields, 'tlp:strict').map((x) => x.label)).toEqual(['amber+strict']);
        expect(suggest(fields, 'STATE:Acc')[0]).toMatchObject({
            insert: 'state:accepted',
            complete: true,
        });
    });

    it('keeps a comparator for fields that compare, and nothing for unknown or open-ended fields', () => {
        expect(suggest(fields, 'tlp:>=am')[0]?.insert).toBe('tlp:>=amber');
        expect(suggest(fields, 'nope:x')).toEqual([]);
        expect(suggest(fields, 'created:2026')).toEqual([]);
    });

    it('drops the value already typed in full', () => {
        expect(suggest(fields, 'tag:key')).toEqual([]);
    });
});

describe('accept', () => {
    it('replaces the token and ends a finished term with a space', () => {
        const input = 'beacon sta';
        const token = tokenAt(input, input.length);
        const [field] = suggest(fields, token.text);
        if (field === undefined) throw new Error('no suggestion');
        expect(accept(input, token, field)).toEqual({ text: 'beacon state:', caret: 13 });
        const next = tokenAt('beacon state:ac', 15);
        const [value] = suggest(fields, next.text);
        if (value === undefined) throw new Error('no suggestion');
        expect(accept('beacon state:ac', next, value)).toEqual({
            text: 'beacon state:accepted ',
            caret: 22,
        });
    });
});
