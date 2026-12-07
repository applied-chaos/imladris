/** The Timeline filter as the page's query string and as chips; the server is the one source of truth. */

import * as states from '@/lib/states';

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

type ActorSide = App.Timeline.ActorSide;
type EventBasis = App.Timeline.EventBasis;

export const actorSides: readonly ActorSide[] = ['attacker', 'responder', 'other', 'unknown'];
export const bases: readonly EventBasis[] = [
    'measured',
    'inferred',
    'assumed',
    'owner-stated',
    'unresolved',
];

const BASIS_LABELS: Record<EventBasis, string> = {
    measured: 'Measured',
    inferred: 'Inferred',
    assumed: 'Assumed',
    'owner-stated': 'Owner-stated',
    unresolved: 'Unresolved',
};

export function basisLabel(basis: EventBasis): string {
    return BASIS_LABELS[basis];
}

/** Null reads as `unknown` (ADR 0040). */
export function actorOf(e: { actor_side: ActorSide | null }): ActorSide {
    return e.actor_side ?? 'unknown';
}

/** `initial-access` as `Initial access`. */
export function categoryText(name: string): string {
    const text = name.replace(/-/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
}

export type RoleField = 'source' | 'target';

const roleTerm = (field: RoleField): RegExp => new RegExp(`(^|\\s)${field}:(\\S+)`, 'gi');

/** Codes of the `source:` or `target:` term in the free grammar text; the struct has no key for link roles. */
export function roleCodes(text: string, field: RoleField): string[] {
    return [...text.matchAll(roleTerm(field))].flatMap((m) =>
        (m[2] ?? '')
            .split(',')
            .map((c) => c.trim().toUpperCase())
            .filter((c) => c !== ''),
    );
}

/** The grammar text with its `source:`/`target:` term replaced by `codes` (removed when empty). */
export function withRoleCodes(text: string, field: RoleField, codes: readonly string[]): string {
    const rest = text.replace(roleTerm(field), ' ').replace(/\s+/g, ' ').trim();
    return codes.length === 0 ? rest : `${rest} ${field}:${codes.join(',')}`.trim();
}

/** The count shown beside a filter option; zero when the server listed none. */
export function countOf(options: readonly App.Data.TimelineCountData[], value: string): number {
    return options.find((o) => o.value === value)?.count ?? 0;
}

export function emptyFilter(): Filter {
    return {
        review_state: [],
        host: [],
        user_account: [],
        observation: [],
        time_from: null,
        time_to: null,
        kind: [],
        text: '',
        threat_actor: '',
        attack_pattern: '',
        author: '',
        citations: 'all',
        include_host_ips: true,
        tag: [],
        category: '',
        highlighted: false,
        filter: '',
        actor_side: [],
        basis: [],
        facts: false,
    };
}

/** Query parameters for `GET /incidents/{code}/timeline`; empty parts are left out. */
export function filterQuery(filter: Filter, columns: readonly string[] = []): Query {
    const query: Query = {};
    const lists = {
        review_state: filter.review_state,
        kind: filter.kind,
        host: filter.host,
        user_account: filter.user_account,
        observation: filter.observation,
        tag: filter.tag,
        actor_side: filter.actor_side ?? [],
        basis: filter.basis ?? [],
    };
    for (const [key, values] of Object.entries(lists)) {
        if (values.length > 0) {
            query[key] = [...values];
        }
    }
    const scalars: Record<string, string | null> = {
        from: filter.time_from,
        to: filter.time_to,
        text: filter.text,
        threat_actor: filter.threat_actor,
        attack_pattern: filter.attack_pattern,
        author: filter.author,
        category: filter.category,
        highlighted: filter.highlighted ? '1' : null,
        facts: filter.facts ? '1' : null,
        filter: filter.filter,
        citations: filter.citations === 'all' ? null : filter.citations,
        include_host_ips: filter.include_host_ips ? null : '0',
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

/** A message for text that is not a real UTC instant; null when empty or valid. */
export function timeError(value: string): string | null {
    const text = fromInputTime(value);
    if (text === null) {
        return null;
    }
    const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})Z$/.exec(text);
    if (match === null) {
        return 'Use a UTC time like 2026-12-04 09:00 or 2026-12-04T09:00:00Z.';
    }
    const [year, month, day, hour, minute, second] = match.slice(1).map(Number) as [
        number,
        number,
        number,
        number,
        number,
        number,
    ];
    const date = new Date(Date.UTC(year, month - 1, day, hour, minute, second));
    const real =
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day &&
        hour < 24 &&
        minute < 60 &&
        second < 60;
    return real ? null : 'That date or time does not exist.';
}

/** Both ends of the range, or an error per end; the range must not run backwards. */
export function rangeErrors(from: string, to: string): { from: string | null; to: string | null } {
    const errors = { from: timeError(from), to: timeError(to) };
    const start = fromInputTime(from);
    const end = fromInputTime(to);
    if (
        errors.from === null &&
        errors.to === null &&
        start !== null &&
        end !== null &&
        start > end
    ) {
        errors.to = 'To must not be before From.';
    }
    return errors;
}

export type RangePreset = 'last_24_hours' | 'last_7_days' | 'whole_incident' | 'event_day';

const isoSeconds = (date: Date): string => `${date.toISOString().slice(0, 19)}Z`;

/** UTC range text for a preset; `eventTime` is the open Event's time (null when none), `whole_incident` leaves the range unset. */
export function presetRange(
    preset: RangePreset,
    now: Date,
    eventTime: string | null,
): { from: string; to: string } | null {
    switch (preset) {
        case 'last_24_hours':
            return { from: isoSeconds(new Date(now.getTime() - 86_400_000)), to: isoSeconds(now) };
        case 'last_7_days':
            return {
                from: isoSeconds(new Date(now.getTime() - 7 * 86_400_000)),
                to: isoSeconds(now),
            };
        case 'whole_incident':
            return { from: '', to: '' };
        case 'event_day': {
            if (eventTime === null) {
                return null;
            }
            const day = eventTime.slice(0, 10);
            return { from: `${day}T00:00:00Z`, to: `${day}T23:59:59Z` };
        }
    }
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

/** Saved filters stored before Tags, Categories and ADR 0040 lack those keys. */
export function normaliseFilter(
    filter: Partial<Filter> &
        Omit<
            Filter,
            'tag' | 'category' | 'highlighted' | 'filter' | 'actor_side' | 'basis' | 'facts'
        >,
): Filter {
    return {
        ...filter,
        tag: filter.tag ?? [],
        category: filter.category ?? '',
        highlighted: filter.highlighted ?? false,
        filter: filter.filter ?? '',
        actor_side: filter.actor_side ?? [],
        basis: filter.basis ?? [],
        facts: filter.facts ?? false,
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

/** `Name (CODE)` for each code the Incident's Observations know, else the bare code; null when none are set. */
export function codeSummary(
    codes: readonly string[],
    names: ReadonlyMap<string, string>,
): string | null {
    if (codes.length === 0) {
        return null;
    }
    return codes.map((c) => (names.has(c) ? `${names.get(c)} (${c})` : c)).join(', ');
}

export interface AuthorOption {
    value: string;
    label: string;
}

/** People first, then Agents, each once; an Agent is shown by its username as the Timeline's Author column does. */
export function authorOptions(
    members: readonly { username: string; display_name: string }[],
    agents: readonly string[],
): AuthorOption[] {
    const people = members.map((m) => ({
        value: m.username,
        label: `${m.display_name} (${m.username})`,
    }));
    const seen = new Set(people.map((p) => p.value));
    const bots = [...new Set(agents)]
        .filter((a) => !seen.has(a))
        .map((a) => ({ value: a, label: `${a} (Agent)` }));
    return [...people, ...bots];
}

/** The Author chip's summary: the person's name when known, else the username. */
export function authorSummary(author: string, options: readonly AuthorOption[]): string | null {
    return author === '' ? null : (options.find((o) => o.value === author)?.label ?? author);
}

export function nameSummary(
    codes: readonly string[],
    names: ReadonlyMap<string, string>,
): string | null {
    return codes.length === 0 ? null : codes.map((c) => names.get(c) ?? c).join(', ');
}

export function addressesByHost(
    relationships: readonly App.Data.RelationshipData[],
): ReadonlyMap<string, string> {
    const byHost = new Map<string, string[]>();
    for (const r of relationships) {
        if (r.type === 'assigned-to' && r.review_state !== 'rejected') {
            byHost.set(r.target.code, [...(byHost.get(r.target.code) ?? []), r.source.name]);
        }
    }
    return new Map([...byHost].map(([host, addresses]) => [host, addresses.join(' ')]));
}

const CITATION_LABELS: Record<App.Timeline.CitationFilter, string> = {
    all: 'All',
    cites: 'Cited',
    without: 'Uncited',
};

/** The export page's filter (only the keys that narrow) as a whole Filter. */
export function exportFilter(narrowing: Partial<Filter>): Filter {
    return { ...emptyFilter(), ...narrowing };
}

/** `Label: value` per part of the filter that narrows the Timeline; defaults are left out. */
export function filterTerms(filter: Filter): string[] {
    const list = (label: string, values: readonly string[]): string[] =>
        values.length === 0 ? [] : [`${label}: ${values.join(', ')}`];
    const one = (label: string, value: string): string[] =>
        value === '' ? [] : [`${label}: ${value}`];
    return [
        ...(filter.time_from === null && filter.time_to === null
            ? []
            : [`When: ${rangeLabel(filter)}`]),
        ...list('Kind', filter.kind.map(kindLabel)),
        ...list(
            'Review State',
            filter.review_state.map((s) => states.reviewState[s].label),
        ),
        ...list(
            'Actor side',
            (filter.actor_side ?? []).map((a) => states.actorSide[a].label),
        ),
        ...list('Basis', (filter.basis ?? []).map(basisLabel)),
        ...list('Host', filter.host),
        ...(filter.host.length > 0 && !filter.include_host_ips
            ? ["Not on the Host's IP Addresses"]
            : []),
        ...list('User Account', filter.user_account),
        ...list('Observation', filter.observation),
        ...one('Threat Actor', filter.threat_actor),
        ...one('Attack Pattern', filter.attack_pattern),
        ...one('Author', filter.author),
        ...(filter.citations === 'all' ? [] : [`Citations: ${CITATION_LABELS[filter.citations]}`]),
        ...list('Tag', filter.tag ?? []),
        ...one('Category', filter.category ? categoryText(filter.category) : ''),
        ...(filter.highlighted ? ['Highlighted only'] : []),
        ...(filter.facts ? ['Facts only'] : []),
        ...one('Search', filter.text),
        ...one('Filter', filter.filter ?? ''),
    ];
}
