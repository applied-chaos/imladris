import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from './api';
import { isAbort, send, upload } from './upload';

class FakeXhr {
    static last: FakeXhr;
    headers: Record<string, string> = {};
    upload: { onprogress: ((e: ProgressEvent) => void) | null } = { onprogress: null };
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    ontimeout: (() => void) | null = null;
    onabort: (() => void) | null = null;
    responseType = '';
    status = 0;
    statusText = '';
    responseText = '';
    method = '';
    url = '';
    body: unknown;
    aborted = false;
    constructor() {
        FakeXhr.last = this;
    }
    open(method: string, url: string) {
        this.method = method;
        this.url = url;
    }
    setRequestHeader(name: string, value: string) {
        this.headers[name] = value;
    }
    getResponseHeader(name: string) {
        return name === 'ETag' ? '"abc"' : null;
    }
    send(body: unknown) {
        this.body = body;
    }
    abort() {
        this.aborted = true;
        this.onabort?.();
    }
    progress(loaded: number, total: number) {
        this.upload.onprogress?.({ lengthComputable: true, loaded, total } as ProgressEvent);
    }
    respond(status: number, text: string, statusText = '') {
        this.status = status;
        this.responseText = text;
        this.statusText = statusText;
        this.onload?.();
    }
}

beforeEach(() => {
    vi.stubGlobal('XMLHttpRequest', FakeXhr);
    document.cookie = 'XSRF-TOKEN=tok%3D';
});
afterEach(() => vi.unstubAllGlobals());

describe('upload', () => {
    it('sends the XSRF header and reports progress, then parses the JSON', async () => {
        const seen: number[] = [];
        const body = new FormData();
        const promise = upload<{ id: string }>('POST', '/api/x', body, {
            onProgress: ({ loaded, total }) => seen.push(loaded / total),
        });
        const xhr = FakeXhr.last;
        expect(xhr.headers['X-XSRF-TOKEN']).toBe('tok=');
        expect(xhr.headers.Accept).toBe('application/json');
        expect(xhr.headers['Content-Type']).toBeUndefined();
        xhr.progress(25, 100);
        xhr.progress(100, 100);
        xhr.respond(201, '{"id":"a"}');
        await expect(promise).resolves.toEqual({ id: 'a' });
        expect(seen).toEqual([0.25, 1]);
    });

    it('sets the blob type as the content type', async () => {
        const promise = upload('POST', '/api/x', new Blob(['{}'], { type: 'application/json' }));
        expect(FakeXhr.last.headers['Content-Type']).toBe('application/json');
        FakeXhr.last.respond(200, '');
        await promise;
    });

    it('rejects with the server message as an ApiError, field errors kept', async () => {
        const promise = upload('POST', '/api/x', new FormData());
        FakeXhr.last.respond(
            422,
            '{"message":"The file is too large.","errors":{"file":["Too large."]}}',
        );
        const error = await promise.catch((e: unknown) => e);
        expect(error).toBeInstanceOf(ApiError);
        expect((error as ApiError).message).toBe('The file is too large.');
        expect((error as ApiError).firstError('file')).toBe('Too large.');
    });

    it('falls back to the status text when the body is not JSON', async () => {
        const promise = upload('POST', '/api/x', new FormData());
        FakeXhr.last.respond(413, '<html>', 'Payload Too Large');
        await expect(promise).rejects.toMatchObject({ status: 413, message: 'Payload Too Large' });
    });

    it('rejects on a network failure', async () => {
        const promise = upload('POST', '/api/x', new FormData());
        FakeXhr.last.onerror?.();
        await expect(promise).rejects.toThrow(/connection failed/);
    });
});

describe('send', () => {
    it('aborts the request when the signal fires', async () => {
        const controller = new AbortController();
        const promise = send('PUT', 'https://s/1', new Blob(['x']), { signal: controller.signal });
        controller.abort();
        const error = await promise.catch((e: unknown) => e);
        expect(isAbort(error)).toBe(true);
        expect(FakeXhr.last.aborted).toBe(true);
    });

    it('rejects at once when already aborted', async () => {
        const controller = new AbortController();
        controller.abort();
        await expect(
            send('PUT', 'u', new Blob(['x']), { signal: controller.signal }),
        ).rejects.toSatisfy(isAbort);
    });

    it('exposes response headers', async () => {
        const promise = send('PUT', 'u', new Blob(['x']));
        FakeXhr.last.respond(200, '');
        const response = await promise;
        expect(response.ok).toBe(true);
        expect(response.header('ETag')).toBe('"abc"');
    });
});
