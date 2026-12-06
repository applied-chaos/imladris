import { describe, expect, it } from 'vitest';
import {
    canOfferAll,
    categoryBody,
    codesTarget,
    commonKind,
    emptySelection,
    resultMessage,
    scopeFilter,
    tagBody,
    target,
    toggleOne,
    togglePage,
} from './bulk';

const scope = {
    filter: '',
    q: '',
    kind: null,
    review_state: null,
    verdict: null,
    show_merged: false,
};

describe('scopeFilter', () => {
    it('folds separate controls into the grammar', () => {
        expect(
            scopeFilter({
                ...scope,
                filter: 'tag:x',
                kind: 'host',
                review_state: 'proposed',
                q: 'two words',
                show_merged: true,
            }),
        ).toBe('tag:x kind:host state:proposed merged:include "two words"');
    });
    it('does not duplicate a field already in the filter', () => {
        expect(scopeFilter({ ...scope, filter: 'kind:file', kind: 'host' })).toBe('kind:file');
    });
});

describe('selection', () => {
    it('toggles page and rows, and offers all matching only for a full page with more behind it', () => {
        const page = ['HO-001', 'HO-002'];
        const sel = togglePage(emptySelection, page);
        expect(canOfferAll(sel, page, 5)).toBe(true);
        expect(canOfferAll(sel, page, 2)).toBe(false);
        const one = toggleOne(sel, 'HO-001');
        expect([...one.codes]).toEqual(['HO-002']);
        expect(togglePage(sel, page).codes.size).toBe(0);
    });
    it('builds bodies', () => {
        const sel = togglePage(emptySelection, ['HO-001']);
        expect(tagBody(target(sel, 'f'), 'add', 'x', 'red')).toEqual({
            type: 'observations',
            codes: ['HO-001'],
            action: 'add',
            name: 'x',
            color: 'red',
        });
        expect(tagBody(target({ ...sel, allMatching: true }, 'f'), 'remove', 'x', 'red')).toEqual({
            type: 'observations',
            filter: 'f',
            action: 'remove',
            name: 'x',
        });
        expect(categoryBody(target(sel, ''), null)).toEqual({
            type: 'observations',
            codes: ['HO-001'],
            category: null,
        });
    });
    it('finds a common kind', () => {
        const rows = [
            { code: 'A', kind: 'host' },
            { code: 'B', kind: 'file' },
        ];
        expect(commonKind(rows, toggleOne(emptySelection, 'A'))).toBe('host');
        expect(commonKind(rows, togglePage(emptySelection, ['A', 'B']))).toBeNull();
    });
    it('words the result', () => {
        expect(resultMessage({ matched: 3, changed: 2, skipped: 1 })).toBe('2 changed, 1 skipped');
    });
});

describe('code-only selections', () => {
    it('sends codes without a type for mixed lists', () => {
        const sel = togglePage(emptySelection, ['EVT-001', 'FD-002']);
        expect(tagBody(codesTarget(sel), 'remove', 'x', 'red')).toEqual({
            codes: ['EVT-001', 'FD-002'],
            action: 'remove',
            name: 'x',
        });
        expect(categoryBody(codesTarget(sel), null)).toEqual({
            codes: ['EVT-001', 'FD-002'],
            category: null,
        });
    });
});
