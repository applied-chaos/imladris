import { serialiseTerm } from '@/lib/filter';

export type FilterField = App.Data.FilterFieldData;

export interface Suggestion {
    /** Replaces the token under the caret. */
    insert: string;
    label: string;
    detail: string;
    /** A field leaves the caret after `field:` for its value; a value ends the term. */
    complete: boolean;
}

export interface Token {
    start: number;
    end: number;
    text: string;
}

/** The whitespace-delimited word around the caret; a quoted value counts as one word. */
export function tokenAt(input: string, caret: number): Token {
    let start = 0;
    let quoted = false;
    for (let i = 0; i < caret; i++) {
        const c = input[i];
        if (c === '"') {
            quoted = !quoted;
        } else if (!quoted && c !== undefined && /\s/.test(c)) {
            start = i + 1;
        }
    }
    let end = caret;
    while (end < input.length && !/\s/.test(input[end] ?? '')) {
        end++;
    }
    return { start, end, text: input.slice(start, end) };
}

const comparator = /^(>=|<=|>|<)/;

export const humanise = (word: string): string => {
    const spaced = word.replace(/_/g, ' ');
    return spaced.charAt(0).toUpperCase() + spaced.slice(1);
};

function fieldDetail(field: FilterField): string {
    if (field.values.length > 0) {
        const head = field.values.slice(0, 4).join(', ');
        return field.values.length > 4 ? `${head}, …` : head;
    }
    return field.hint;
}

/** Field names for a bare word, values for `field:partial`; at most `limit`, prefix matches first. */
export function suggest(fields: readonly FilterField[], token: string, limit = 8): Suggestion[] {
    const negated = token.startsWith('-');
    const body = negated ? token.slice(1) : token;
    const colon = body.indexOf(':');
    if (colon < 0) {
        if (body === '' && token !== '') {
            return [];
        }
        const want = body.toLowerCase();
        return rank(
            fields.map((f) => f.name),
            want,
        )
            .slice(0, limit)
            .map((name) => {
                const field = fields.find((f) => f.name === name);
                return {
                    insert: `${negated ? '-' : ''}${name}:`,
                    label: `${name}:`,
                    detail: field === undefined ? '' : fieldDetail(field),
                    complete: false,
                };
            });
    }
    const name = body.slice(0, colon).toLowerCase();
    const field = fields.find((f) => f.name === name);
    if (field === undefined) {
        return [];
    }
    const raw = body.slice(colon + 1);
    const prefix = field.compares ? (comparator.exec(raw)?.[0] ?? '') : '';
    const partial = raw.slice(prefix.length).replace(/^"/, '').toLowerCase();
    return rank(field.values, partial)
        .filter((value) => value.toLowerCase() !== partial || prefix !== '')
        .slice(0, limit)
        .map((value) => ({
            insert: serialiseTerm({
                field: name,
                value: `${prefix}${value}`,
                negated,
                quoted: false,
            }),
            label: value,
            detail: '',
            complete: true,
        }));
}

function rank(options: readonly string[], want: string): string[] {
    if (want === '') {
        return [...options];
    }
    const starts = options.filter((o) => o.toLowerCase().startsWith(want));
    const contains = options.filter(
        (o) => !o.toLowerCase().startsWith(want) && o.toLowerCase().includes(want),
    );
    return [...starts, ...contains];
}

/** The draft with the token replaced; a finished term gets a trailing space so typing goes on with the next one. */
export function accept(
    input: string,
    token: Token,
    suggestion: Suggestion,
): { text: string; caret: number } {
    const rest = input.slice(token.end);
    const tail = suggestion.complete && !rest.startsWith(' ') ? ' ' : '';
    const text = `${input.slice(0, token.start)}${suggestion.insert}${tail}${rest}`;
    return { text, caret: token.start + suggestion.insert.length + tail.length };
}
