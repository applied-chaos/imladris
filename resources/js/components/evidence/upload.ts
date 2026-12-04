import { ApiError, api } from '@/lib/api';

export interface UploadFields {
    title: string;
    type: string;
    description?: string;
    source_system: string;
    collection_method: string;
    collected_at: string;
    collected_by?: string;
    supersedes?: string;
    restricted_to?: string[];
}

export interface Markings {
    tlp: string | undefined;
    pap: string | undefined;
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

async function putPart(url: string, body: Blob): Promise<string> {
    let last: unknown;
    for (let attempt = 0; attempt < 3; attempt += 1) {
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

/** Sends the file by the path the policy named and applies any markings; returns the Evidence as saved (pending for multipart). */
export async function uploadEvidence(
    base: string,
    file: File,
    sha256: string,
    fields: UploadFields,
    path: App.Evidence.UploadPath,
    markings: Markings,
    onProgress: (sent: number) => void,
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
        const begun = await api.post<App.Data.MultipartUploadData>(`${base}/evidence/uploads`, {
            ...rest,
            ...(restricted_to === undefined ? {} : { restricted_to }),
            size_bytes: file.size,
            sha256,
            filename: file.name,
        });
        const parts: { number: number; etag: string }[] = [];
        let sent = 0;
        for (const part of begun.parts) {
            const [from, to] = partRange(part.number, begun.part_bytes, file.size);
            parts.push({
                number: part.number,
                etag: await putPart(part.url, file.slice(from, to)),
            });
            sent += to - from;
            onProgress(sent);
        }
        await api.post(`${base}/evidence/${begun.evidence.code}/complete`, { parts });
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
