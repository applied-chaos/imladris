import { onBeforeUnmount, type Ref, watch } from 'vue';
import { SCHEMA_VERSION, settle, withSchemaVersion, xsrfToken } from './api';

/** XMLHttpRequest uploads: fetch cannot report bytes sent. Same headers, CSRF and `ApiError` as `request()`. */

export interface TransferProgress {
    loaded: number;
    total: number;
}

export interface Transfer {
    ok: boolean;
    status: number;
    statusText: string;
    text: string;
    header: (name: string) => string | null;
}

export interface SendOptions {
    headers?: Record<string, string>;
    onProgress?: (progress: TransferProgress) => void;
    signal?: AbortSignal;
}

export const isAbort = (error: unknown): boolean =>
    error instanceof Error && error.name === 'AbortError';

function aborted(): Error {
    const error = new Error('The upload was cancelled.');
    error.name = 'AbortError';
    return error;
}

/** Sends `body` and resolves with the raw response for any HTTP status; rejects only on network failure or abort. */
export function send(
    method: string,
    url: string,
    body: XMLHttpRequestBodyInit,
    options: SendOptions = {},
): Promise<Transfer> {
    return new Promise((resolve, reject) => {
        const { signal } = options;
        if (signal?.aborted) {
            reject(aborted());
            return;
        }
        const xhr = new XMLHttpRequest();
        const onAbort = (): void => xhr.abort();
        signal?.addEventListener('abort', onAbort, { once: true });
        const done = (): void => signal?.removeEventListener('abort', onAbort);

        xhr.open(method, url);
        for (const [name, value] of Object.entries(options.headers ?? {})) {
            xhr.setRequestHeader(name, value);
        }
        xhr.responseType = 'text';
        xhr.upload.onprogress = (event) => {
            if (event.lengthComputable) {
                options.onProgress?.({ loaded: event.loaded, total: event.total });
            }
        };
        xhr.onload = () => {
            done();
            resolve({
                ok: xhr.status >= 200 && xhr.status < 300,
                status: xhr.status,
                statusText: xhr.statusText,
                text: xhr.responseText,
                header: (name) => xhr.getResponseHeader(name),
            });
        };
        xhr.onerror = () => {
            done();
            reject(new Error('The connection failed before the upload finished.'));
        };
        xhr.ontimeout = xhr.onerror;
        xhr.onabort = () => {
            done();
            reject(aborted());
        };
        xhr.send(body);
    });
}

/** `request()` for a file body, with progress and cancel. `T` is the route's documented Data class. */
export async function upload<T = never>(
    method: 'POST' | 'PUT' | 'PATCH',
    url: string,
    body: FormData | Blob,
    options: SendOptions & { parse?: (raw: unknown) => T } = {},
): Promise<T> {
    const { parse, headers, ...rest } = options;
    const sent: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrfToken(),
        ...headers,
    };
    if (!(body instanceof FormData) && body.type !== '') {
        sent['Content-Type'] = body.type;
    }
    if (body instanceof FormData) {
        body.set('schema_version', String(SCHEMA_VERSION));
    }
    const response = await send(
        method,
        body instanceof FormData ? url : withSchemaVersion(url),
        body,
        {
            ...rest,
            headers: sent,
        },
    );
    return settle(response.ok, response.status, response.statusText, response.text, parse);
}

/** Warns before the tab closes or navigates away while `active` is true. */
export function useUnloadGuard(active: Ref<boolean>): void {
    const handler = (event: BeforeUnloadEvent): void => {
        event.preventDefault();
    };
    const stop = watch(
        active,
        (on) => {
            if (on) {
                window.addEventListener('beforeunload', handler);
            } else {
                window.removeEventListener('beforeunload', handler);
            }
        },
        { immediate: true },
    );
    onBeforeUnmount(() => {
        stop();
        window.removeEventListener('beforeunload', handler);
    });
}
