import { describe, expect, it } from 'vitest';
import {
    clock,
    emptyFilter,
    filterQuery,
    fromInputTime,
    normaliseFilter,
    parseCodes,
    parseTags,
    queryString,
    rangeLabel,
    skewFor,
    skewText,
    toInputTime,
} from './query';

describe('filterQuery', () => {
    it('leaves empty parts out and renames the time range', () => {
        expect(filterQuery(emptyFilter())).toEqual({});
        const filter = {
            ...emptyFilter(),
            host: ['HO-001', 'HO-002'],
            time_from: '2026-11-27T00:00:00Z',
            kind: 'network' as const,
            text: 'rclone',
            citations: 'without' as const,
        };
        expect(filterQuery(filter, ['time', 'event'])).toEqual({
            host: ['HO-001', 'HO-002'],
            from: '2026-11-27T00:00:00Z',
            kind: 'network',
            text: 'rclone',
            citations: 'without',
            columns: ['time', 'event'],
        });
    });

    it('sends tag, category and highlighted only when set', () => {
        const filter = {
            ...emptyFilter(),
            tag: ['phish', 'c2'],
            category: 'detection',
            highlighted: true,
        };
        expect(filterQuery(filter)).toEqual({
            tag: ['phish', 'c2'],
            category: 'detection',
            highlighted: '1',
        });
        expect(filterQuery({ ...emptyFilter(), highlighted: false })).toEqual({});
    });

    it('parses tag names and defaults older saved filters', () => {
        expect(parseTags(' Phish, c2  phish ')).toEqual(['phish', 'c2']);
        const { tag, category, highlighted, ...old } = emptyFilter();
        expect(normaliseFilter(old)).toEqual(emptyFilter());
        expect(normaliseFilter({ ...old, tag: ['a'] }).tag).toEqual(['a']);
    });

    it('prints lists in the bracket form the server reads', () => {
        expect(queryString({ host: ['HO-001', 'HO-002'], text: 'a b' })).toBe(
            '?host%5B%5D=HO-001&host%5B%5D=HO-002&text=a+b',
        );
        expect(queryString({})).toBe('');
    });
});

describe('time helpers', () => {
    it('reads and writes UTC instants as typed', () => {
        expect(fromInputTime('2026-11-27T08:30')).toBe('2026-11-27T08:30:00Z');
        expect(fromInputTime('2026-11-27T08:30:05')).toBe('2026-11-27T08:30:05Z');
        expect(fromInputTime('')).toBeNull();
        expect(fromInputTime(' 2026-11-27 08:30 ')).toBe('2026-11-27T08:30:00Z');
        expect(fromInputTime('2026-11-27T08:30:05Z')).toBe('2026-11-27T08:30:05Z');
        expect(fromInputTime('yesterday')).toBe('yesterday');
        expect(toInputTime('2026-11-27T08:30:00Z')).toBe('2026-11-27T08:30:00Z');
        expect(toInputTime(null)).toBe('');
    });

    it('labels ranges, skew and recorded clock time', () => {
        expect(
            rangeLabel({
                ...emptyFilter(),
                time_from: '2026-11-27T00:00:00Z',
                time_to: '2026-11-30T00:00:00Z',
            }),
        ).toBe('2026-11-27 to 2026-11-30 UTC');
        expect(rangeLabel({ ...emptyFilter(), time_to: '2026-11-30T00:00:00Z' })).toBe(
            'Until 2026-11-30 UTC',
        );
        expect(skewText('+3m12s')).toBe('+3 m 12 s');
        expect(clock('2026-11-28T02:25:48Z')).toBe('02:25:48');
    });

    it('splits typed codes', () => {
        expect(parseCodes('ho-001, HO-002  ho-003')).toEqual(['HO-001', 'HO-002', 'HO-003']);
    });
});

describe('skewFor', () => {
    const skew = (code: string) => ({ code: 'CS-001', host: { code } }) as App.Data.SkewData;

    it("picks the Host's Clock Skew from the Incident list, or null without a 404 round trip", () => {
        expect(skewFor([skew('HO-001'), skew('HO-002')], 'HO-002')?.host.code).toBe('HO-002');
        expect(skewFor([skew('HO-001')], 'HO-009')).toBeNull();
    });
});
