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

export function termValue(filter: string, field: string): string | null {
    return parseFilter(filter).terms.find((t) => t.field === field && !t.negated)?.value ?? null;
}

export function withTerm(filter: string, field: string, value: string | null): string {
    const parsed = parseFilter(filter);
    const terms = parsed.terms.filter((t) => t.field !== field);
    if (value !== null) {
        terms.push({ field, value, negated: false, quoted: false });
    }
    return serialiseFilter({ text: parsed.text, terms });
}
