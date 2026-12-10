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

    /** Field errors of a 422, keyed by the request field (`items.0.name`). */
    get errors(): Record<string, string[]> {
        const errors = isRecord(this.body) ? this.body.errors : undefined;
        if (!isRecord(errors)) {
            return {};
        }
        return Object.fromEntries(
            Object.entries(errors).filter((entry): entry is [string, string[]] =>
                Array.isArray(entry[1]),
            ),
        );
    }

    firstError(field: string): string | undefined {
        return this.errors[field]?.[0];
    }
}

/** Codes (`EV-001`, `FD-002`) a 409 or 422 names in `ConflictData.codes`; empty for any other error. */
export function conflictCodes(error: unknown): string[] {
    if (!(error instanceof ApiError) || !isRecord(error.body)) {
        return [];
    }
    const codes = error.body.codes;
    return Array.isArray(codes)
        ? codes.filter((code): code is string => typeof code === 'string')
        : [];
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

/** The request-body schema version the server requires on every write (`App\\Http\\Api\\SchemaVersion::CURRENT`). */
export const SCHEMA_VERSION = 1;

/** Query-string form of the schema version, for a write with no JSON or form body (DELETE, a raw Blob). */
export function withSchemaVersion(url: string): string {
    return `${url}${url.includes('?') ? '&' : '?'}schema_version=${SCHEMA_VERSION}`;
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

/**
 * `T` is the contract: the generated `App.Data.*` type the route's Scramble docs declare. Callers must state it
 * (the default `never` fails to compile when they use an unstated result) and may pass `parse` to check the shape.
 */
export async function request<T = never>(
    method: Method,
    url: string,
    body?: unknown,
    parse?: (raw: unknown) => T,
): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const init: RequestInit = { method, headers, credentials: 'same-origin' };
    if (method !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrfToken();
    }
    let target = url;
    if (body instanceof FormData) {
        body.set('schema_version', String(SCHEMA_VERSION));
        init.body = body;
    } else if (body instanceof Blob) {
        headers['Content-Type'] = body.type;
        init.body = body;
        target = withSchemaVersion(url);
    } else if (isRecord(body) && method !== 'GET') {
        headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify({ schema_version: SCHEMA_VERSION, ...body });
    } else if (method !== 'GET') {
        target = withSchemaVersion(url);
    }

    const response = await fetch(target, init);
    return settle(response.ok, response.status, response.statusText, await response.text(), parse);
}

/** Turns a finished response into `T` or an `ApiError`; shared with the XHR upload helper so both fail alike. */
export function settle<T = never>(
    ok: boolean,
    status: number,
    statusText: string,
    text: string,
    parse?: (raw: unknown) => T,
): T {
    const parsed: unknown = text === '' ? undefined : parseJson(text);
    if (!ok) {
        const message =
            isRecord(parsed) && typeof parsed.message === 'string' ? parsed.message : statusText;
        throw new ApiError(status, parsed, message);
    }
    // The one place JSON becomes T; the route's documented Data class vouches for the shape unless `parse` checks it.
    return parse === undefined ? (parsed as T) : parse(parsed);
}

function parseJson(text: string): unknown {
    try {
        return JSON.parse(text);
    } catch {
        return text;
    }
}

export const api = {
    get: <T = never>(url: string, parse?: (raw: unknown) => T) =>
        request<T>('GET', url, undefined, parse),
    post: <T = never>(url: string, body?: unknown, parse?: (raw: unknown) => T) =>
        request<T>('POST', url, body, parse),
    put: <T = never>(url: string, body?: unknown, parse?: (raw: unknown) => T) =>
        request<T>('PUT', url, body, parse),
    patch: <T = never>(url: string, body?: unknown, parse?: (raw: unknown) => T) =>
        request<T>('PATCH', url, body, parse),
    delete: <T = void>(url: string, parse?: (raw: unknown) => T) =>
        request<T>('DELETE', url, undefined, parse),
};
