import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const get = vi.fn();
const put = vi.fn();
vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    api: {
        post: (...args: unknown[]) => post(...args),
        get: (...args: unknown[]) => get(...args),
        put: (...args: unknown[]) => put(...args),
    },
}));

const send = vi.fn();
vi.mock('@/lib/upload', () => ({
    isAbort: (e: unknown) => e instanceof Error && e.name === 'AbortError',
    send: (...args: unknown[]) => send(...args),
    upload: vi.fn(),
}));

const reply = (etag: string | null, status = 200) => ({
    ok: status < 300,
    status,
    header: (name: string) => (name === 'ETag' ? etag : null),
});

const { newSession, putPart, uploadEvidence } = await import('./upload');

const fields = {
    title: 't',
    type: 'file',
    source_system: 's',
    collection_method: 'm',
    collected_at: '2026-12-03T07:30:00Z',
} as const;
const begun = {
    evidence: { code: 'EV-001', version: 1 },
    part_bytes: 2,
    parts: [
        { number: 1, url: 'https://s/1' },
        { number: 2, url: 'https://s/2' },
    ],
};

afterEach(() => {
    vi.restoreAllMocks();
    post.mockReset();
});

describe('multipart upload retry', () => {
    it('reuses the pending item and stored parts after a failed part', async () => {
        post.mockResolvedValueOnce(begun).mockResolvedValue(undefined);
        send.mockReset()
            .mockResolvedValueOnce(reply('"a"'))
            .mockRejectedValueOnce(new Error('network'))
            .mockRejectedValueOnce(new Error('network'))
            .mockRejectedValueOnce(new Error('network'))
            .mockResolvedValueOnce(reply('"b"'));
        vi.stubGlobal('setTimeout', (fn: () => void) => fn());
        const session = newSession();
        const file = new File(['abcd'], 'f.txt');

        await expect(
            uploadEvidence(
                '/api/incidents/INC-0001',
                file,
                'h',
                fields,
                'multipart',
                { tlp: undefined, pap: undefined },
                () => undefined,
                session,
            ),
        ).rejects.toThrow('network');
        await uploadEvidence(
            '/api/incidents/INC-0001',
            file,
            'h',
            fields,
            'multipart',
            { tlp: undefined, pap: undefined },
            () => undefined,
            session,
        );

        const begins = post.mock.calls.filter(([url]) => String(url).endsWith('/evidence/uploads'));
        expect(begins).toHaveLength(1);
        expect(send).toHaveBeenCalledTimes(5);
        expect(post).toHaveBeenLastCalledWith('/api/incidents/INC-0001/evidence/EV-001/complete', {
            parts: [
                { number: 1, etag: '"a"' },
                { number: 2, etag: '"b"' },
            ],
        });
    });
});

describe('putPart', () => {
    it('backs off between attempts', async () => {
        send.mockReset().mockRejectedValue(new Error('down'));
        const waits: number[] = [];
        await expect(
            putPart('u', new Blob(['x']), { wait: async (ms) => void waits.push(ms) }),
        ).rejects.toThrow('down');
        expect(waits).toEqual([500, 1000]);
    });

    it('does not retry a cancelled part', async () => {
        const error = new Error('cancelled');
        error.name = 'AbortError';
        send.mockReset().mockRejectedValue(error);
        await expect(putPart('u', new Blob(['x']))).rejects.toBe(error);
        expect(send).toHaveBeenCalledTimes(1);
    });

    it('reports bytes within the part, never past its size', async () => {
        send.mockReset().mockImplementation(async (_m, _u, _b, options) => {
            options.onProgress({ loaded: 2, total: 9 });
            options.onProgress({ loaded: 9, total: 9 });
            return reply('"e"');
        });
        const seen: number[] = [];
        await putPart('u', new Blob(['abcd']), { onProgress: (n) => seen.push(n) });
        expect(seen).toEqual([2, 4]);
    });
});
