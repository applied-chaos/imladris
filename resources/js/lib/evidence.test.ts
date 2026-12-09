import { describe, expect, it } from 'vitest';
import { integrity, isFinal, shortDigest } from './evidence';

const base = {
    state: 'stored',
    claimed_sha256: 'a'.repeat(64),
    claimed_size: 5,
    stored_sha256: 'a'.repeat(64),
    stored_size: 5,
} as App.Data.EvidenceItemData;

describe('evidence helpers', () => {
    it('calls stored bytes verified only when digest and size match the claim', () => {
        expect(integrity(base)).toBe('verified');
        expect(integrity({ ...base, stored_size: 6 })).toBe('mismatch');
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
