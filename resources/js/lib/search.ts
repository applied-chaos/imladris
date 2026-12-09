import type { Tone } from '@/components/ui/Badge.vue';
import { formatUtc } from '@/lib/format';

type Hit = App.Data.SearchHitData;
type Kind = App.Search.SearchKind;
type Match = App.Search.SearchMatch;
/** The form as text inputs hold it: an unset enum filter is the empty string. */
export type SearchForm = { [K in keyof App.Data.SearchQueryData]: string };

export function searchForm(query: App.Data.SearchQueryData): SearchForm {
    return Object.fromEntries(Object.entries(query).map(([key, value]) => [key, value ?? ''])) as SearchForm;
}

export const kindLabels: Record<Kind, string> = {
    incident: 'Incident',
    evidence: 'Evidence',
    observation: 'Observation',
    assertion: 'Assertion',
    action: 'Action',
    entity: 'Entity',
    investigation: 'Investigation',
    vulnerability: 'Vulnerability',
};

export const kinds = Object.keys(kindLabels) as Kind[];

export const kindTones: Record<Kind, Tone> = {
    incident: 'plain',
    evidence: 'plain',
    observation: 'info',
    assertion: 'info',
    action: 'plain',
    entity: 'plain',
    investigation: 'plain',
    vulnerability: 'plain',
};

export const matchLabels: Record<Match, string> = {
    reference: 'Typed reference',
    identifier: 'Entity Identifier',
    text: 'Text match',
    filter: 'Filters',
};

export const withheldText = 'Content withheld (Restricted Evidence)';

/** The page a hit opens. An Observation has no page of its own, so it opens its Incident's timeline. */
export function hitHref(hit: Hit): string {
    const incident = hit.incident_reference;
    switch (hit.kind) {
        case 'incident':
            return `/incidents/${hit.reference}`;
        case 'entity':
            return `/entities/${hit.reference}`;
        case 'vulnerability':
            return `/vulnerabilities/${hit.reference}`;
        case 'evidence':
            return `/incidents/${incident}/evidence/${hit.reference}`;
        case 'assertion':
            return `/incidents/${incident}/assertions/${hit.reference}`;
        case 'investigation':
            return `/incidents/${incident}/investigations/${hit.reference}`;
        case 'action':
            return `/incidents/${incident}`;
        case 'observation':
            return `/incidents/${incident}/timeline`;
    }
}

export function hitTitle(hit: Hit): string {
    return hit.content_withheld ? withheldText : (hit.title ?? hit.reference);
}

export function timeText(time: App.Data.TimelineTimeData | null): string | null {
    const start = time?.earliest ?? null;
    const end = time?.latest ?? null;
    if (start === null && end === null) {
        return null;
    }
    if (start === null || end === null || start === end) {
        return formatUtc((start ?? end) as string);
    }
    return `${formatUtc(start)} to ${formatUtc(end)}`;
}

/** Query parameters for the form: only what is filled in, with the cursor when asked for the next page. */
export function searchQuery(form: SearchForm, cursor?: string): Record<string, string> {
    const query: Record<string, string> = {};
    for (const [key, value] of Object.entries(form)) {
        const text = value.trim();
        if (text !== '') {
            query[key] = text;
        }
    }
    if (query.identifier === undefined) {
        delete query.namespace;
        delete query.at;
    }
    if (cursor !== undefined) {
        query.cursor = cursor;
    }
    return query;
}
