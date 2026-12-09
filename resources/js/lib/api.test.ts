import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError, api, conflictCodes, isStale, xsrfToken } from './api';

function respond(status: number, body: unknown): void {
    vi.stubGlobal(
        'fetch',
        vi
            .fn()
            .mockResolvedValue(
                new Response(body === undefined ? null : JSON.stringify(body), { status }),
            ),
    );
}

afterEach(() => vi.unstubAllGlobals());

function lastInit(): RequestInit {
    const init = vi.mocked(fetch).mock.calls[0]?.[1];
    if (init === undefined) {
        throw new Error('fetch was not called with options');
    }
    return init;
}

describe('api', () => {
    it('reads the decoded XSRF cookie', () => {
        expect(xsrfToken('a=1; XSRF-TOKEN=ab%3D%3D; b=2')).toBe('ab==');
        expect(xsrfToken('a=1')).toBe('');
    });

    it('sends the XSRF header and JSON body on writes only', async () => {
        document.cookie = 'XSRF-TOKEN=tok%3D';
        respond(200, { ok: true });
        await api.patch('/api/x', { version: 1 });
        const init = lastInit();
        expect(init.headers).toMatchObject({
            'X-XSRF-TOKEN': 'tok=',
            'Content-Type': 'application/json',
            Accept: 'application/json',
        });
        expect(init.body).toBe('{"schema_version":1,"version":1}');

        respond(200, []);
        await api.get('/api/x');
        const get = lastInit();
        expect(get.headers).not.toHaveProperty('X-XSRF-TOKEN');
    });

    it('returns undefined for 204', async () => {
        respond(204, undefined);
        await expect(api.delete('/api/x')).resolves.toBeUndefined();
    });

    it('throws ApiError with field errors on 422', async () => {
        respond(422, { message: 'Invalid', errors: { title: ['Required'] } });
        const error = await api.post('/api/x', {}).catch((e: unknown) => e);
        expect(error).toBeInstanceOf(ApiError);
        expect((error as ApiError).status).toBe(422);
        expect((error as ApiError).firstError('title')).toBe('Required');
        expect(isStale(error)).toBe(false);
    });

    it('recognises a 409 stale body and exposes the current record', async () => {
        respond(409, { message: 'Stale', current: { version: 3 } });
        const error = await api.patch('/api/x', {}).catch((e: unknown) => e);
        expect(isStale<{ version: number }>(error)).toBe(true);
        if (isStale<{ version: number }>(error)) {
            expect(error.body.current.version).toBe(3);
        }
    });

    it('does not treat a conflict without a current record as stale', async () => {
        respond(409, { message: 'Last Lead' });
        expect(isStale(await api.delete('/api/x').catch((e: unknown) => e))).toBe(false);
    });
});

describe('conflictCodes', () => {
    it('reads codes from a ConflictData body and ignores anything else', () => {
        expect(
            conflictCodes(new ApiError(409, { message: 'x', codes: ['EV-001', 'FD-002'] }, 'x')),
        ).toEqual(['EV-001', 'FD-002']);
        expect(conflictCodes(new ApiError(409, { message: 'x' }, 'x'))).toEqual([]);
        expect(conflictCodes(new Error('EV-001'))).toEqual([]);
    });
});
