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
