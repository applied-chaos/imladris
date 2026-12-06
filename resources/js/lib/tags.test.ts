import { describe, expect, it } from 'vitest';
import { highlightClass, highlightColour, TAG_COLOURS, tagClass, tagNameError } from './tags';

const tag = (name: string, color: App.Tags.TagColour | null): App.Data.TagData => ({
    name,
    color,
    scope: 'incident',
});

describe('tagNameError', () => {
    it('accepts a-z, 0-9, hyphens and colons up to 50 characters', () => {
        expect(tagNameError('lateral-move-2')).toBeNull();
        expect(tagNameError('needs:legal')).toBeNull();
        expect(tagNameError('a'.repeat(50))).toBeNull();
    });

    it('refuses empty, long and other characters', () => {
        expect(tagNameError('')).toMatch(/Enter/);
        expect(tagNameError('a'.repeat(51))).toMatch(/at most 50/);
        expect(tagNameError('Upper')).toMatch(/a-z/);
        expect(tagNameError('with space')).toMatch(/a-z/);
        expect(tagNameError('under_score')).toMatch(/a-z/);
    });
});

describe('colours', () => {
    it('has the eight palette names', () => {
        expect(TAG_COLOURS).toHaveLength(8);
        expect(tagClass('teal')).toBe('tag-teal');
        expect(tagClass(null)).toBe('');
    });

    it('highlights with the first coloured Tag', () => {
        const tags = [tag('a', null), tag('b', 'pink'), tag('c', 'red')];
        expect(highlightColour(tags)).toBe('pink');
        expect(highlightClass(tags)).toBe('has-highlight tag-pink');
        expect(highlightClass([tag('a', null)])).toBe('');
        expect(highlightClass([])).toBe('');
    });
});
