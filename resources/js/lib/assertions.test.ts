import { describe, expect, it } from 'vitest';
import {
    detailEntries,
    assertionHref,
    intervalText,
    linkGroups,
    linkHref,
    staleLinkNote,
    typeLabels,
    types,
} from './assertions';

const link = {
    relation: 'supports',
    kind: 'assertion',
    target_id: 'a',
    target_reference: 'AST-2',
    revision_id: 'r',
    revision_number: 1,
    target_is_current: true,
    target_type: 'execution',
    summary: 'x',
    content_withheld: false,
} as App.Data.AssertionLinkData;

describe('assertion helpers', () => {
    it('labels every type', () => {
        expect(types).toHaveLength(Object.keys(typeLabels).length);
        expect(typeLabels.other).toBe('Other');
    });

    it('prints an interval and leaves an unknown bound unknown', () => {
        expect(intervalText({ earliest: null, latest: null })).toBe('Time unknown');
        expect(
            intervalText({
                earliest: '2026-10-14T03:14:00+00:00',
                latest: '2026-10-14T03:14:00+00:00',
            }),
        ).toBe('2026-10-14 03:14');
        expect(intervalText({ earliest: '2026-10-14T03:14:00+00:00', latest: null })).toBe(
            '2026-10-14 03:14 to …',
        );
    });

    it('splits links by relation', () => {
        const groups = linkGroups([link, { ...link, relation: 'contradicts' }]);
        expect(groups.supports).toHaveLength(1);
        expect(groups.contradicts).toHaveLength(1);
    });

    it('turns details into label and text pairs', () => {
        expect(detailEntries(null)).toEqual([]);
        expect(
            detailEntries({ data_description: 'Payroll', accounts: ['a', 'b'], bytes: 10 }),
        ).toEqual([
            { label: 'Data description', text: 'Payroll' },
            { label: 'Accounts', text: 'a, b' },
            { label: 'Bytes', text: '10' },
        ]);
    });

    it('links to an Assertion page, with an as-of time when given, and not to an Observation', () => {
        expect(assertionHref('INC-1', 'AST-3')).toBe('/incidents/INC-1/assertions/AST-3');
        expect(assertionHref('INC-1', 'AST-3', '2026-12-10T09:00:00+00:00')).toBe(
            '/incidents/INC-1/assertions/AST-3?as_of=2026-12-10T09%3A00%3A00%2B00%3A00',
        );
        expect(linkHref('INC-1', link)).toBe('/incidents/INC-1/assertions/AST-2');
        expect(linkHref('INC-1', { ...link, kind: 'observation' })).toBeNull();
    });

    it('notes support given against an older Revision', () => {
        expect(staleLinkNote(link)).toBeNull();
        expect(staleLinkNote({ ...link, target_is_current: false })).toBe(
            'Made against Revision 1; AST-2 has since been revised',
        );
    });
});
