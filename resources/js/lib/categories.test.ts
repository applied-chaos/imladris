import { describe, expect, it } from 'vitest';
import { categoryUrl, groupCategories, pickerOptions } from './categories';

function cat(name: string, kind: string | null, retired = false): App.Data.CategoryData {
    return {
        id: name,
        subject: kind === null ? 'event' : 'observation',
        kind,
        name,
        retired,
        version: 1,
    };
}

describe('groupCategories', () => {
    it('puts Events first, then Observation kinds in form order', () => {
        const groups = groupCategories([
            cat('c2', 'file'),
            cat('lateral', null),
            cat('c1', 'host'),
            cat('c3', 'file'),
        ]);
        expect(groups.map((g) => g.title)).toEqual(['Events', 'Host', 'File']);
        expect(groups[2]?.items.map((c) => c.name)).toEqual(['c2', 'c3']);
    });
});

describe('pickerOptions', () => {
    it('drops retired entries', () => {
        expect(pickerOptions([cat('a', null), cat('b', null, true)], null)).toEqual([
            { name: 'a', retired: false },
        ]);
    });
    it('keeps a retired current value, marked and first', () => {
        expect(pickerOptions([cat('a', null)], 'old')).toEqual([
            { name: 'old', retired: true },
            { name: 'a', retired: false },
        ]);
    });
    it('does not duplicate an active current value', () => {
        expect(pickerOptions([cat('a', null)], 'a')).toEqual([{ name: 'a', retired: false }]);
    });
});

describe('categoryUrl', () => {
    it('adds kind only for Observations', () => {
        expect(categoryUrl('event', null)).toBe('/api/categories?subject=event');
        expect(categoryUrl('observation', 'host')).toBe(
            '/api/categories?subject=observation&kind=host',
        );
    });
});
