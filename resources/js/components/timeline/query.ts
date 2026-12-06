/** The Timeline filter as the page's query string and as chips; the server is the one source of truth. */

export type Filter = App.Data.TimelineFilterData;
export type Query = Record<string, string | string[]>;

type ReviewState = App.Records.ReviewState;
type EventKind = App.Timeline.EventKind;

export const reviewStates: readonly ReviewState[] = ['accepted', 'proposed', 'rejected'];

const KIND_LABELS: Record<EventKind, string> = {
    authentication: 'Authentication',
    execution: 'Execution',
    network: 'Network',
    file: 'File',
    other: 'Other',
    incident_status: 'Incident status',
};
const KIND_ORDER: readonly EventKind[] = [
    'authentication',
    'execution',
    'network',
    'file',
    'other',
    'incident_status',
];

export const kinds: { value: EventKind; label: string }[] = KIND_ORDER.map((value) => ({
    value,
    label: KIND_LABELS[value],
}));

/** Kinds a person may record; the server writes `incident_status` Events itself. */
export const recordableKinds = kinds.filter((k) => k.value !== 'incident_status');

export function reviewStateFrom(values: readonly string[]): ReviewState[] {
    return reviewStates.filter((state) => values.includes(state));
}

export function kindLabel(kind: EventKind): string {
    return KIND_LABELS[kind];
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
        tag: [],
        category: '',
        highlighted: false,
        filter: '',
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
        tag: filter.tag,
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
        category: filter.category,
        highlighted: filter.highlighted ? '1' : null,
        filter: filter.filter,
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

/** Instants are typed as UTC text (`2026-11-27T00:00:00Z`) everywhere; a native datetime control would follow the browser locale. */
export function toInputTime(iso: string | null): string {
    return iso ?? '';
}

/** Normalises `2026-11-27 08:30` or `2026-11-27T08:30:05` to a full instant; anything else goes to the server as typed, which names the problem. */
export function fromInputTime(value: string): string | null {
    const text = value.trim();
    if (text === '') {
        return null;
    }
    const match = /^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?Z?$/.exec(text);
    return match === null ? text : `${match[1]}T${match[2]}${match[3] ?? ':00'}Z`;
}

export function parseCodes(text: string): string[] {
    return text
        .split(/[\s,]+/)
        .map((code) => code.trim().toUpperCase())
        .filter((code) => code !== '');
}

/** Tag names as typed: lower case, split on spaces and commas, no repeats. */
export function parseTags(text: string): string[] {
    return [
        ...new Set(
            text
                .split(/[\s,]+/)
                .map((name) => name.trim().toLowerCase())
                .filter((name) => name !== ''),
        ),
    ];
}

/** Saved filters stored before Tags and Categories lack those keys. */
export function normaliseFilter(
    filter: Partial<Filter> & Omit<Filter, 'tag' | 'category' | 'highlighted' | 'filter'>,
): Filter {
    return {
        ...filter,
        tag: filter.tag ?? [],
        category: filter.category ?? '',
        highlighted: filter.highlighted ?? false,
        filter: filter.filter ?? '',
    };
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

/** The Host's live Clock Skew from the Incident list; null when it has none. */
export function skewFor(
    skews: readonly App.Data.SkewData[],
    host: string,
): App.Data.SkewData | null {
    return skews.find((s) => s.host.code === host) ?? null;
}
