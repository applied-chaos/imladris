// Mirrors app/Filters/FilterParser.php tokenisation. Field names and value meaning are the server's business.
export type FilterTerm = { field: string; value: string; negated: boolean; quoted: boolean };
export type ParsedFilter = { text: string[]; terms: FilterTerm[] };

const token = /(?<neg>-)?(?:(?<field>[A-Za-z][A-Za-z0-9_]*):)?(?<val>"(?:[^"\\]|\\.)*"|\S+)/g;

const unquote = (raw: string): string => raw.slice(1, -1).replace(/\\(["\\])/g, '$1');
const quote = (value: string): string => `"${value.replace(/(["\\])/g, '\\$1')}"`;

export function parseFilter(input: string): ParsedFilter {
    const text: string[] = [];
    const terms: FilterTerm[] = [];
    for (const m of input.matchAll(token)) {
        const g = m.groups ?? {};
        const raw = g.val ?? '';
        const quoted = raw.startsWith('"');
        const value = quoted && raw.length >= 2 && raw.endsWith('"') ? unquote(raw) : raw;
        const negated = (g.neg ?? '') !== '';
        if (g.field) {
            terms.push({ field: g.field.toLowerCase(), value, negated, quoted });
        } else {
            text.push(negated ? `-${value}` : value);
        }
    }
    return { text, terms };
}

const needsQuote = (value: string): boolean => /[\s"\\]/.test(value);

export function serialiseTerm(term: FilterTerm): string {
    const value =
        term.quoted || needsQuote(term.value) || term.value === '' ? quote(term.value) : term.value;
    return `${term.negated ? '-' : ''}${term.field}:${value}`;
}

export function serialiseText(word: string): string {
    return needsQuote(word) || /^-?[A-Za-z][A-Za-z0-9_]*:/.test(word) ? quote(word) : word;
}

export function serialiseFilter(parsed: ParsedFilter): string {
    return [...parsed.terms.map(serialiseTerm), ...parsed.text.map(serialiseText)].join(' ');
}

export function hasOpenQuote(input: string): boolean {
    let open = false;
    for (let i = 0; i < input.length; i++) {
        const c = input[i];
        if (c === '\\' && open) {
            i++;
        } else if (c === '"') {
            open = !open;
        }
    }
    return open;
}

export function commitDraft(
    chips: FilterTerm[],
    draft: string,
): { terms: FilterTerm[]; draft: string } {
    const closed = hasOpenQuote(draft) ? `${draft}"` : draft;
    const parsed = parseFilter(closed);
    return { terms: [...chips, ...parsed.terms], draft: parsed.text.map(serialiseText).join(' ') };
}

export const termLabel = (term: FilterTerm): string => serialiseTerm(term);

export type FilterFieldSpec = { field: string; label: string; hint: string; options?: string[] };

export const filterFields: FilterFieldSpec[] = [
    { field: 'kind', label: 'Kind', hint: 'host,ip_address' },
    { field: 'attr', label: 'Attribute', hint: 'NAME=VALUE or NAME~VALUE' },
    { field: 'ip', label: 'IP in CIDR', hint: '10.0.0.0/8' },
    {
        field: 'verdict',
        label: 'Verdict',
        hint: 'malicious',
        options: ['malicious', 'suspicious', 'benign', 'unknown', 'none'],
    },
    { field: 'related', label: 'Related to', hint: 'HO-001 or HO-001/uses' },
    { field: 'on', label: 'On Host', hint: 'HO-003' },
    { field: 'seen', label: 'Seen (UTC day)', hint: '>=2026-01-01 or A..B' },
    { field: 'merged', label: 'Merged', hint: 'include', options: ['include', 'only', 'no'] },
    { field: 'cve', label: 'CVE', hint: 'CVE-2024-1234' },
    { field: 'cvss', label: 'CVSS', hint: '>=7' },
    { field: 'kev', label: 'In KEV', hint: 'yes', options: ['yes', 'no'] },
];

// An empty value is dropped so a blank submit never adds a term the server would refuse.
export function addTerm(
    chips: FilterTerm[],
    field: string,
    value: string,
    negated: boolean,
): FilterTerm[] {
    const trimmed = value.trim();
    return trimmed === '' ? chips : [...chips, { field, value: trimmed, negated, quoted: false }];
}

/** The value of the first non-negated `field:` term, or null when the filter has none. */
export function termValue(filter: string, field: string): string | null {
    return parseFilter(filter).terms.find((t) => t.field === field && !t.negated)?.value ?? null;
}

/** Replaces every `field:` term with one holding `value`; null removes them. Other terms and text stay. */
export function withTerm(filter: string, field: string, value: string | null): string {
    const parsed = parseFilter(filter);
    const terms = parsed.terms.filter((t) => t.field !== field);
    if (value !== null) {
        terms.push({ field, value, negated: false, quoted: false });
    }
    return serialiseFilter({ text: parsed.text, terms });
}
