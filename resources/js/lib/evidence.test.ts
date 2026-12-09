import { describe, expect, it } from 'vitest';
import { contentUrl, integrity, isFinal, parseRange, shortDigest } from './evidence';

const base = {
    state: 'stored',
    claimed_sha256: 'a'.repeat(64),
    claimed_size: 5,
    stored_sha256: 'a'.repeat(64),
    stored_size: 5,
    metadata_withheld: false,
} as App.Data.EvidenceItemData;

describe('evidence helpers', () => {
    it('calls stored bytes verified only when digest and size match the claim', () => {
        expect(integrity(base)).toBe('verified');
        expect(integrity({ ...base, stored_size: 6 })).toBe('mismatch');
    });

    it('does not call stored bytes verified when the digests are withheld', () => {
        expect(
            integrity({
                ...base,
                claimed_sha256: null,
                stored_sha256: null,
                metadata_withheld: true,
            }),
        ).toBe('withheld');
    });

    it('treats failed as a mismatch and in-flight states as pending', () => {
        expect(
            integrity({ ...base, state: 'failed', stored_sha256: null, stored_size: null }),
        ).toBe('mismatch');
        expect(
            integrity({ ...base, state: 'verifying', stored_sha256: null, stored_size: null }),
        ).toBe('pending');
    });

    it('knows the final states and shortens digests', () => {
        expect(isFinal('stored') && isFinal('failed')).toBe(true);
        expect(isFinal('uploading')).toBe(false);
        expect(shortDigest('abcdef0123456789')).toBe('abcdef012345…');
        expect(shortDigest(null)).toBe('-');
    });
});

describe('cited ranges', () => {
    it('parses byte and line references and rejects the rest', () => {
        expect(parseRange('bytes:0-99')).toEqual({ kind: 'bytes', first: 0, last: 99 });
        expect(parseRange(' lines:10-20 ')).toEqual({ kind: 'lines', first: 10, last: 20 });
        expect(parseRange('lines:0-4')).toBeNull();
        expect(parseRange('bytes:9-2')).toBeNull();
        expect(parseRange('record:evt-1')).toBeNull();
        expect(parseRange('lines:1-2; drop')).toBeNull();
    });

    it('builds the content URL for a range', () => {
        expect(contentUrl('INC-1', 'EVD-2', { kind: 'lines', first: 3, last: 4 })).toBe(
            '/api/v1/incidents/INC-1/evidence/EVD-2/content?lines=3-4',
        );
    });
});
