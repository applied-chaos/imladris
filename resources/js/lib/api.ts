/** Typed same-origin calls to the JSON API (`/api/*`) with the session cookie and Laravel's XSRF header. */

export type Stale<T> = { message: string; current: T };

export class ApiError extends Error {
    constructor(
        readonly status: number,
        readonly body: unknown,
        message: string,
    ) {
        super(message);
        this.name = 'ApiError';
    }

    /** Field errors of a 422, keyed by the request field (`citations.0.evidence`). */
    get errors(): Record<string, string[]> {
        const errors = isRecord(this.body) ? this.body.errors : undefined;
        return isRecord(errors) ? (errors as Record<string, string[]>) : {};
    }

    firstError(field: string): string | undefined {
        return this.errors[field]?.[0];
    }
}

/** A 409 whose body is `{message, current}`, the shape of every `App.Data.Stale*`. */
export function isStale<T>(error: unknown): error is ApiError & { body: Stale<T> } {
    return (
        error instanceof ApiError &&
        error.status === 409 &&
        isRecord(error.body) &&
        typeof error.body.message === 'string' &&
        'current' in error.body
    );
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null;
}

export function xsrfToken(cookie: string = document.cookie): string {
    const match = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/.exec(cookie);
    return match?.[1] === undefined ? '' : decodeURIComponent(match[1]);
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export async function request<T>(method: Method, url: string, body?: unknown): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const init: RequestInit = { method, headers, credentials: 'same-origin' };
    if (method !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrfToken();
    }
    if (body instanceof FormData) {
        init.body = body;
    } else if (body instanceof Blob) {
        headers['Content-Type'] = body.type;
        init.body = body;
    } else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(body);
    }

    const response = await fetch(url, init);
    const text = await response.text();
    const parsed: unknown = text === '' ? undefined : parseJson(text);
    if (!response.ok) {
        const message =
            isRecord(parsed) && typeof parsed.message === 'string'
                ? parsed.message
                : response.statusText;
        throw new ApiError(response.status, parsed, message);
    }
    return parsed as T;
}

function parseJson(text: string): unknown {
    try {
        return JSON.parse(text);
    } catch {
        return text;
    }
}

export const api = {
    get: <T>(url: string) => request<T>('GET', url),
    post: <T>(url: string, body?: unknown) => request<T>('POST', url, body),
    put: <T>(url: string, body?: unknown) => request<T>('PUT', url, body),
    patch: <T>(url: string, body?: unknown) => request<T>('PATCH', url, body),
    delete: <T = void>(url: string) => request<T>('DELETE', url),
};
