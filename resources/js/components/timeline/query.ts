/** The Timeline filter as the page's query string and as chips; the server is the one source of truth. */

export type Filter = App.Data.TimelineFilterData;
export type Query = Record<string, string | string[]>;

export const reviewStates = ['accepted', 'proposed', 'rejected'] as const;

export const kinds: { value: App.Timeline.EventKind; label: string }[] = [
    { value: 'authentication', label: 'Authentication' },
    { value: 'execution', label: 'Execution' },
    { value: 'network', label: 'Network' },
    { value: 'file', label: 'File' },
    { value: 'other', label: 'Other' },
    { value: 'incident_status', label: 'Incident status' },
];

export function kindLabel(kind: string): string {
    return kinds.find((k) => k.value === kind)?.label ?? kind;
}

export function emptyFilter(): Filter {
    return {
        review_state: [],
        host: [],
        user_account: [],
        observation: [],
        time_from: null,
        time_to: null,
        kind: null,
        text: '',
        threat_actor: '',
        attack_pattern: '',
        author: '',
        citations: 'all',
    };
}

/** Query parameters for `GET /incidents/{code}/timeline`; empty parts are left out. */
export function filterQuery(filter: Filter, columns: readonly string[] = []): Query {
    const query: Query = {};
    const lists = {
        review_state: filter.review_state,
        host: filter.host,
        user_account: filter.user_account,
        observation: filter.observation,
    };
    for (const [key, values] of Object.entries(lists)) {
        if (values.length > 0) {
            query[key] = [...values];
        }
    }
    const scalars: Record<string, string | null> = {
        from: filter.time_from,
        to: filter.time_to,
        kind: filter.kind,
        text: filter.text,
        threat_actor: filter.threat_actor,
        attack_pattern: filter.attack_pattern,
        author: filter.author,
        citations: filter.citations === 'all' ? null : filter.citations,
    };
    for (const [key, value] of Object.entries(scalars)) {
        if (value !== null && value !== '') {
            query[key] = value;
        }
    }
    if (columns.length > 0) {
        query.columns = [...columns];
    }
    return query;
}

export function queryString(query: Query): string {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
        for (const item of Array.isArray(value) ? value : [value]) {
            params.append(Array.isArray(value) ? `${key}[]` : key, item);
        }
    }
    const text = params.toString();
    return text === '' ? '' : `?${text}`;
}

/** `2026-11-27T00:00:00Z` to the value of a `datetime-local` input, and back (the input has no zone, we mean UTC; with `step=1` it carries seconds). */
export function toInputTime(iso: string | null): string {
    return iso === null ? '' : iso.slice(0, 16);
}

export function fromInputTime(value: string): string | null {
    return value === '' ? null : `${value.length === 16 ? `${value}:00` : value}Z`;
}

export function parseCodes(text: string): string[] {
    return text
        .split(/[\s,]+/)
        .map((code) => code.trim().toUpperCase())
        .filter((code) => code !== '');
}

export function rangeLabel(filter: Filter): string {
    const day = (iso: string | null): string => (iso === null ? '' : iso.slice(0, 10));
    if (filter.time_from !== null && filter.time_to !== null) {
        return `${day(filter.time_from)} to ${day(filter.time_to)} UTC`;
    }
    return filter.time_from !== null
        ? `From ${day(filter.time_from)} UTC`
        : `Until ${day(filter.time_to)} UTC`;
}

/** `+3m12s` as the server prints it, spaced as the mockup does: `+3 m 12 s`. */
export function skewText(label: string): string {
    return label.replace(/(\d+)([hms])/g, '$1 $2 ').trim();
}

/** `02:25:48` from an ISO time. */
export function clock(iso: string): string {
    return iso.slice(11, 19);
}
