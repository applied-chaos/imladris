import { afterEach, describe, expect, it, vi } from 'vitest';
import { loadCitableEvidence } from './citations';

describe('loadCitableEvidence', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('keeps registered Evidence the viewer can read in full', async () => {
        const rows = [
            {
                view: 'full',
                code: 'EV-001',
                title: 'Disk',
                status: 'registered',
                sha256: 'a'.repeat(64),
            },
            {
                view: 'full',
                code: 'EV-002',
                title: 'Upload',
                status: 'pending',
                sha256: 'b'.repeat(64),
            },
            {
                view: 'restricted',
                code: 'EV-003',
                title: 'Hidden',
                status: 'registered',
                sha256: 'c'.repeat(64),
            },
        ];
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue(new Response(JSON.stringify(rows), { status: 200 })),
        );

        expect(await loadCitableEvidence('INC-0001')).toEqual([
            { code: 'EV-001', title: 'Disk', sha256: 'a'.repeat(64) },
        ]);
    });

    it('rejects when the list does not load, so the page can say so', async () => {
        vi.stubGlobal(
            'fetch',
            vi
                .fn()
                .mockResolvedValue(
                    new Response(JSON.stringify({ message: 'Nope' }), { status: 500 }),
                ),
        );

        await expect(loadCitableEvidence('INC-0001')).rejects.toThrow('Nope');
    });
});
