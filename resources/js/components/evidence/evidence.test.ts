import { describe, expect, it } from 'vitest';
import { formatBytes, hiddenNumbers, markingChoices, toUtcIso, typeLabel } from './evidence';
import { hashFile } from './hash';
import { inlineForm, partRange } from './upload';

describe('evidence helpers', () => {
    it('formats sizes in decimal units as the mockups do', () => {
        expect(formatBytes(512)).toBe('512 B');
        expect(formatBytes(14_000)).toBe('14.0 KB');
        expect(formatBytes(2_300_000_000)).toBe('2.3 GB');
        expect(formatBytes(640_000_000)).toBe('640 MB');
    });

    it('reads a typed UTC time and refuses nonsense', () => {
        expect(toUtcIso('2026-12-03 07:30')).toBe('2026-12-03T07:30:00Z');
        expect(toUtcIso('2026-12-03T07:30:15Z')).toBe('2026-12-03T07:30:15Z');
        expect(toUtcIso('yesterday')).toBeNull();
        expect(toUtcIso('2026-13-40 07:30')).toBeNull();
    });

    it('offers only the Incident default or stricter unless the person may loosen', () => {
        expect(markingChoices(['CLEAR', 'GREEN', 'AMBER', 'RED'], 'AMBER', false)).toEqual([
            'AMBER',
            'RED',
        ]);
        expect(markingChoices(['CLEAR', 'GREEN', 'AMBER', 'RED'], 'AMBER', true)).toEqual([
            'CLEAR',
            'GREEN',
            'AMBER',
            'RED',
        ]);
    });

    it('finds the custody numbers a restricted viewer is not shown', () => {
        expect(hiddenNumbers([{ number: 1 }, { number: 2 }, { number: 5 }])).toEqual([3, 4]);
        expect(hiddenNumbers([])).toEqual([]);
    });

    it('labels types with spaces', () => {
        expect(typeLabel('log_extract')).toBe('log extract');
    });
});

describe('upload', () => {
    it('slices parts by number and clamps the last one', () => {
        expect(partRange(1, 100, 250)).toEqual([0, 100]);
        expect(partRange(3, 100, 250)).toEqual([200, 250]);
    });

    it('builds the inline form with restricted_to[] and no empty fields', () => {
        const form = inlineForm(
            {
                title: 'T',
                type: 'file',
                source_system: 's',
                collection_method: 'm',
                collected_at: 'z',
                supersedes: '',
                restricted_to: ['a', 'b'],
            },
            new File(['x'], 'x.log'),
            'ab',
        );
        expect(form.getAll('restricted_to[]')).toEqual(['a', 'b']);
        expect(form.has('supersedes')).toBe(false);
        expect(form.get('sha256')).toBe('ab');
        expect((form.get('file') as File).name).toBe('x.log');
    });
});

describe('hashFile', () => {
    it('matches the known SHA-256 of "abc" and reports progress', async () => {
        const seen: number[] = [];
        const digest = await hashFile(new Blob(['abc']), (done) => seen.push(done));
        expect(digest).toBe('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
        expect(seen).toEqual([3]);
    });
});
