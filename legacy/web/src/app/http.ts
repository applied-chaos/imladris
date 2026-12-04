import type { components } from "./api-schema";

export type Schemas = components["schemas"];

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly detail: string,
  ) {
    super(detail);
  }
}

export type Http = <T>(method: string, path: string, body?: unknown) => Promise<T>;

function describe(detail: unknown, fallback: string): string {
  if (typeof detail === "string") return detail;
  if (Array.isArray(detail)) {
    return detail.map((d: { msg?: string }) => d.msg ?? JSON.stringify(d)).join("; ");
  }
  return fallback;
}

/** A body turns the request into a JSON POST (file exports); otherwise it is a GET. */
export type FetchBlob = (path: string, body?: unknown) => Promise<Blob>;

async function failure(response: Response): Promise<ApiError> {
  const text = await response.text();
  let detail: unknown;
  try {
    detail = (JSON.parse(text) as { detail?: unknown } | undefined)?.detail;
  } catch {
    detail = undefined;
  }
  return new ApiError(response.status, describe(detail, response.statusText));
}

function authorised(token: () => string | null, headers: Record<string, string> = {}) {
  const bearer = token();
  return bearer ? { ...headers, Authorization: `Bearer ${bearer}` } : headers;
}

/** A FormData body is sent as multipart; anything else as JSON. */
export function makeHttp(token: () => string | null): Http {
  return async <T>(method: string, path: string, body?: unknown): Promise<T> => {
    const headers = authorised(token, { Accept: "application/json" });
    const init: RequestInit = { method, headers };
    if (body instanceof FormData) {
      init.body = body;
    } else if (body !== undefined) {
      headers["Content-Type"] = "application/json";
      init.body = JSON.stringify(body);
    }
    const response = await fetch(`/api${path}`, init);
    if (!response.ok) throw await failure(response);
    const text = await response.text();
    return (text ? JSON.parse(text) : undefined) as T;
  };
}

export function makeFetchBlob(token: () => string | null): FetchBlob {
  return async (path, body) => {
    const init: RequestInit =
      body === undefined
        ? { headers: authorised(token) }
        : {
            method: "POST",
            headers: authorised(token, { "Content-Type": "application/json" }),
            body: JSON.stringify(body),
          };
    const response = await fetch(`/api${path}`, init);
    if (!response.ok) throw await failure(response);
    return response.blob();
  };
}
