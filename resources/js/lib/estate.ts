import type { Tone } from '@/components/ui/Badge.vue';
import type { IconId } from '@/components/ui/icons';

type Dimension = App.Estate.StateDimension;
type Value = App.Estate.StateValue;
type State = App.Data.EstateStateData;

export const dimensionLabels: Record<Dimension, string> = {
    compromise: 'Compromise',
    containment: 'Containment',
    remediation: 'Remediation',
    coverage: 'Coverage',
};

export const dimensions = Object.keys(dimensionLabels) as Dimension[];

export const valueLabels: Record<Value, string> = {
    unknown: 'Unknown',
    suspected: 'Suspected',
    confirmed: 'Confirmed',
    investigated_no_evidence: 'Investigated, no evidence found',
    not_compromised: 'Not compromised',
    not_contained: 'Not contained',
    partially_contained: 'Partially contained',
    contained: 'Contained',
    not_started: 'Not started',
    in_progress: 'In progress',
    remediated: 'Remediated',
    not_investigated: 'Not investigated',
    investigated_with_findings: 'Investigated, findings',
    exposed: 'Exposed',
    not_exposed: 'Not exposed',
    verified: 'Remediation verified',
};

/** No evidence found is information, never the green of a confirmed clean. */
export const valueTones: Record<Value, Tone> = {
    unknown: 'plain',
    suspected: 'warn',
    confirmed: 'bad',
    investigated_no_evidence: 'info',
    not_compromised: 'ok',
    not_contained: 'bad',
    partially_contained: 'warn',
    contained: 'ok',
    not_started: 'warn',
    in_progress: 'info',
    remediated: 'ok',
    not_investigated: 'warn',
    investigated_with_findings: 'accent',
    exposed: 'bad',
    not_exposed: 'ok',
    verified: 'ok',
};

export const valueIcons: Partial<Record<Value, IconId>> = { unknown: 'v-unknown' };

/** The values a filter on the dimension can ask for: its own, and unknown. Mirrors the server's `StateDimension::values()`. */
export const dimensionValues: Record<Dimension, Value[]> = {
    compromise: [
        'unknown',
        'suspected',
        'confirmed',
        'investigated_no_evidence',
        'not_compromised',
    ],
    containment: ['unknown', 'not_contained', 'partially_contained', 'contained'],
    remediation: ['unknown', 'not_started', 'in_progress', 'remediated'],
    coverage: [
        'unknown',
        'not_investigated',
        'in_progress',
        'investigated_no_evidence',
        'investigated_with_findings',
    ],
};

/** One line per proposal waiting for review, as the cell shows them apart from the current value. */
export function pendingLines(state: State): string[] {
    return state.pending.map((p) => {
        const stale = p.review_status === 'stale' ? ', support changed' : '';
        return `${valueLabels[p.value]} (${p.reference}, ${p.incident}${stale})`;
    });
}

/** One line per other Incident whose accepted reading disagrees with the current one; any line means the Incidents conflict. */
export function conflictLines(state: State): string[] {
    return state.conflicts.map((c) => `${valueLabels[c.value]} (${c.reference}, ${c.incident})`);
}

export interface EstateFilters {
    kind: string;
    q: string;
    pending: boolean;
    vulnerable: boolean;
    values: Partial<Record<Dimension, string>>;
}

/** The query string parameters for the filters, leaving out what is not set. */
export function estateQuery(filters: EstateFilters, cursor?: string): Record<string, string> {
    const params: Record<string, string> = {};
    if (filters.kind !== '') {
        params.kind = filters.kind;
    }
    if (filters.q.trim() !== '') {
        params.q = filters.q.trim();
    }
    if (filters.pending) {
        params.pending = '1';
    }
    if (filters.vulnerable) {
        params.vulnerable = '1';
    }
    for (const dimension of dimensions) {
        const value = filters.values[dimension];
        if (value !== undefined && value !== '') {
            params[dimension] = value;
        }
    }
    if (cursor !== undefined) {
        params.cursor = cursor;
    }
    return params;
}

const vulnerabilityDimensions: readonly string[] = ['exposure', 'exploitation', 'remediation'];

/** The dimension and value an `entity_state` or `vulnerability_state` Assertion's details give, or null for details that name neither. */
export function stateOfDetails(
    details: Record<string, unknown> | null,
): { dimension: Dimension | App.Vulnerabilities.VulnerabilityDimension; value: Value } | null {
    const dimension = details?.dimension;
    const value = details?.value;
    if (
        typeof dimension !== 'string' ||
        typeof value !== 'string' ||
        !(dimension in dimensionLabels || vulnerabilityDimensions.includes(dimension)) ||
        !(value in valueLabels)
    ) {
        return null;
    }
    return {
        dimension: dimension as Dimension | App.Vulnerabilities.VulnerabilityDimension,
        value: value as Value,
    };
}

/** The badge for a State Assertion's value, or null for details that are not a State Assertion's. */
export function stateBadge(
    details: Record<string, unknown> | null,
): { label: string; tone: Tone; icon: IconId | undefined } | null {
    const state = stateOfDetails(details);
    return state === null
        ? null
        : {
              label: valueLabels[state.value],
              tone: valueTones[state.value],
              icon: valueIcons[state.value],
          };
}
