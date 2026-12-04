import { describe, expect, it } from 'vitest';
import { changeLines, fieldLabel } from './historyText';

describe('History wording', () => {
    it('labels audit field names', () => {
        expect(fieldLabel('os')).toBe('Operating system');
        expect(fieldLabel('review_state')).toBe('Review State');
        expect(fieldLabel('some_new_field')).toBe('Some new field');
    });

    it('summarises a creation on one line without empty values', () => {
        expect(
            changeLines('created', [
                { field: 'code', before: '', after: 'HO-001' },
                { field: 'os', before: '', after: 'Windows Server 2022' },
                { field: 'last_seen', before: '', after: '' },
            ]),
        ).toEqual(['Created with Code HO-001, Operating system Windows Server 2022']);
    });

    it('words set, cleared and changed fields', () => {
        expect(
            changeLines('updated', [
                { field: 'os', before: '', after: 'Debian' },
                { field: 'name', before: 'a', after: 'b' },
                { field: 'last_seen', before: '2026-01-01', after: '' },
            ]),
        ).toEqual([
            'Operating system set to "Debian"',
            'Name: "a" to "b"',
            'Last seen cleared (was "2026-01-01")',
        ]);
    });
});
