import type { Pap, Tlp } from '@/components/markings/markings';
import { ApiError, api } from '@/lib/api';

export interface UploadFields {
    title: string;
    type: App.Evidence.EvidenceType;
    description?: string;
    source_system: string;
    collection_method: string;
    collected_at: string;
    collected_by?: string;
    supersedes?: string;
    restricted_to?: string[];
}

export interface Markings {
    tlp: Tlp | undefined;
    pap: Pap | undefined;
}

/** Part `number` (1-based) covers these byte offsets of the file. */
export function partRange(number: number, partBytes: number, size: number): [number, number] {
    return [(number - 1) * partBytes, Math.min(number * partBytes, size)];
}

export function inlineForm(fields: UploadFields, file: File, sha256?: string): FormData {
    const form = new FormData();
    for (const [key, value] of Object.entries(fields)) {
        if (key === 'restricted_to' || value === undefined || value === '') {
            continue;
        }
        form.append(key, String(value));
    }
    for (const username of fields.restricted_to ?? []) {
        form.append('restricted_to[]', username);
    }
    if (sha256 !== undefined) {
        form.append('sha256', sha256);
    }
    form.append('file', file);
    return form;
}

const sleep = (ms: number): Promise<void> => new Promise((resolve) => setTimeout(resolve, ms));

export async function putPart(
    url: string,
    body: Blob,
    wait: (ms: number) => Promise<void> = sleep,
): Promise<string> {
    let last: unknown;
    for (let attempt = 0; attempt < 3; attempt += 1) {
        if (attempt > 0) {
            await wait(500 * 2 ** (attempt - 1));
        }
        try {
            const response = await fetch(url, { method: 'PUT', body });
            const etag = response.headers.get('ETag');
            if (response.ok && etag !== null) {
                return etag;
            }
            last = new Error(
                response.ok
                    ? 'Storage did not return an ETag; check the bucket CORS.'
                    : `Storage answered ${response.status}.`,
            );
        } catch (error) {
            last = error;
        }
    }
    throw last instanceof Error ? last : new Error('A part could not be sent.');
}

/**
 * What a multipart upload has done so far. Keep one per chosen file and pass it again on retry: a failed attempt
 * then carries on with the same pending Evidence and the parts already stored instead of creating another item.
 */
export interface UploadSession {
    begun?: App.Data.MultipartUploadData;
    etags: Map<number, string>;
    completed: boolean;
}

export function newSession(): UploadSession {
    return { etags: new Map(), completed: false };
}

/** Sends the file by the path the policy named and applies any markings; returns the Evidence as saved (pending for multipart). */
export async function uploadEvidence(
    base: string,
    file: File,
    sha256: string,
    fields: UploadFields,
    path: App.Evidence.UploadPath,
    markings: Markings,
    onProgress: (sent: number) => void,
    session: UploadSession = newSession(),
): Promise<App.Data.EvidenceData> {
    let evidence: App.Data.EvidenceData;
    if (path === 'inline') {
        evidence = await api.post<App.Data.EvidenceData>(
            `${base}/evidence`,
            inlineForm(fields, file, sha256),
        );
        onProgress(file.size);
    } else {
        const { restricted_to, ...rest } = fields;
        session.begun ??= await api.post<App.Data.MultipartUploadData>(`${base}/evidence/uploads`, {
            ...rest,
            ...(restricted_to === undefined ? {} : { restricted_to }),
            size_bytes: file.size,
            sha256,
            filename: file.name,
        });
        const begun = session.begun;
        let sent = 0;
        for (const part of begun.parts) {
            const [from, to] = partRange(part.number, begun.part_bytes, file.size);
            if (!session.etags.has(part.number)) {
                session.etags.set(part.number, await putPart(part.url, file.slice(from, to)));
            }
            sent += to - from;
            onProgress(sent);
        }
        if (!session.completed) {
            const parts = begun.parts.map((part) => ({
                number: part.number,
                etag: session.etags.get(part.number) ?? '',
            }));
            await api.post(`${base}/evidence/${begun.evidence.code}/complete`, { parts });
            session.completed = true;
        }
        evidence = begun.evidence;
    }
    if (markings.tlp !== undefined || markings.pap !== undefined) {
        // Settling a multipart upload bumps the version, so read it again rather than trust the one from creation.
        const current = await api.get<App.Data.EvidenceData>(`${base}/evidence/${evidence.code}`);
        await api.put(`${base}/records/${evidence.code}/markings`, {
            version: current.version,
            ...(markings.tlp === undefined ? {} : { tlp: markings.tlp }),
            ...(markings.pap === undefined ? {} : { pap: markings.pap }),
        });
    }
    return evidence;
}

export function describeError(error: unknown): string {
    return error instanceof ApiError || error instanceof Error
        ? error.message
        : 'The upload failed.';
}
