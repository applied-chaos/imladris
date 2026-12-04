import { api } from '@/lib/api';

/** One Citation to send with a new claim. */
export interface CitationDraft {
    evidence: string;
    stance: 'supports' | 'refutes';
    locator: string;
    excerpt: string;
}

export function emptyCitation(evidence = ''): CitationDraft {
    return { evidence, stance: 'supports', locator: '', excerpt: '' };
}

/**
 * Registered Evidence the viewer may read in full, as Citation choices. The Evidence index has no status filter,
 * so the narrowing happens here, once, instead of in each page.
 */
export async function loadCitableEvidence(
    incident: string,
): Promise<App.Data.EvidenceChoiceData[]> {
    const rows = await api.get<(App.Data.EvidenceData | App.Data.RestrictedEvidenceData)[]>(
        `/api/incidents/${incident}/evidence`,
    );
    return rows.flatMap((row) =>
        row.view === 'full' && row.status === 'registered'
            ? [{ code: row.code, title: row.title, sha256: row.sha256 }]
            : [],
    );
}
