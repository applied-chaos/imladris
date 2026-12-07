import { describe, expect, it } from 'vitest';
import { capitalise, expiresIn, formatBytes, humanise, isIsoDate, parseUtc } from './format';

describe('format', () => {
    it('reads a typed UTC time and refuses nonsense', () => {
        expect(parseUtc('2026-12-03 07:30')).toBe('2026-12-03T07:30:00Z');
        expect(parseUtc('2026-12-03T07:30:15Z')).toBe('2026-12-03T07:30:15Z');
        expect(parseUtc('yesterday')).toBeNull();
        expect(parseUtc('2026-13-40 07:30')).toBeNull();
    });

    it('reads only ISO calendar dates', () => {
        expect(isIsoDate('2026-12-05')).toBe(true);
        expect(isIsoDate('05/12/2026')).toBe(false);
        expect(isIsoDate('2026-13-01')).toBe(false);
    });

    it('prints one size style everywhere, decimal units', () => {
        expect(formatBytes(512)).toBe('512 B');
        expect(formatBytes(14_500)).toBe('14.5 KB');
        expect(formatBytes(64_000_000)).toBe('64 MB');
        expect(formatBytes(2_300_000_000)).toBe('2.3 GB');
        expect(formatBytes(640_000_000)).toBe('640 MB');
    });

    it('words past and future expiry', () => {
        const now = new Date('2026-12-04T00:00:00Z');
        expect(expiresIn('2026-12-07T00:00:00Z', now)).toBe('in 3 days');
        expect(expiresIn('2026-12-05T00:00:00Z', now)).toBe('in 1 day');
        expect(expiresIn('2026-12-01T00:00:00Z', now)).toBe('3 days ago');
    });

    it('capitalises and humanises', () => {
        expect(capitalise('open')).toBe('Open');
        expect(humanise('command_output')).toBe('Command output');
    });
});
