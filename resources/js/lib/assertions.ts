import type { Tone } from '@/components/ui/Badge.vue';
import { formatUtc } from '@/lib/format';

type Type = App.Assertions.AssertionType;
type Confidence = App.Assertions.Confidence;
type Link = App.Data.AssertionLinkData;

export const typeLabels: Record<Type, string> = {
    initial_access: 'Initial access',
    execution: 'Execution',
    persistence: 'Persistence',
    privilege_escalation: 'Privilege escalation',
    credential_access: 'Credential access',
    lateral_movement: 'Lateral movement',
    discovery: 'Discovery',
    collection: 'Collection',
    exfiltration: 'Exfiltration',
    command_and_control: 'Command and control',
    impact: 'Impact',
    attribution: 'Attribution',
    entity_state: 'Estate state',
    vulnerability_state: 'Vulnerability state',
    other: 'Other',
};

export const types = Object.keys(typeLabels) as Type[];

export const confidenceLabels: Record<Confidence, string> = {
    unknown: 'Unknown',
    low: 'Low',
    medium: 'Medium',
    high: 'High',
};

export const confidenceTones: Record<Confidence, Tone> = {
    unknown: 'plain',
    low: 'warn',
    medium: 'info',
    high: 'ok',
};

export const methodLabels: Record<App.Assertions.AssessmentMethod, string> = {
    analyst: 'Analyst',
    model: 'Model',
    heuristic: 'Heuristic',
};

/** The interval a claim covers, never filled in when a bound is unknown. */
export function intervalText(time: App.Data.AssertionTimeData): string {
    const { earliest, latest } = time;
    if (earliest === null && latest === null) {
        return 'Time unknown';
    }
    if (earliest === latest && earliest !== null) {
        return formatUtc(earliest);
    }
    return `${earliest === null ? '…' : formatUtc(earliest)} to ${latest === null ? '…' : formatUtc(latest)}`;
}

export interface LinkGroups {
    supports: Link[];
    contradicts: Link[];
}

export function linkGroups(links: Link[]): LinkGroups {
    return {
        supports: links.filter((link) => link.relation === 'supports'),
        contradicts: links.filter((link) => link.relation === 'contradicts'),
    };
}

/** Type-specific details as label and text pairs, in the order the author gave them. */
export function detailEntries(
    details: Record<string, unknown> | null,
): { label: string; text: string }[] {
    if (details === null) {
        return [];
    }
    return Object.entries(details).map(([key, value]) => ({
        label: key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase()),
        text: Array.isArray(value)
            ? value.map(String).join(', ')
            : typeof value === 'object' && value !== null
              ? JSON.stringify(value)
              : String(value),
    }));
}

export function assertionHref(incident: string, assertion: string, asOf?: string): string {
    const base = `/incidents/${incident}/assertions/${assertion}`;
    return asOf === undefined ? base : `${base}?as_of=${encodeURIComponent(asOf)}`;
}

/** Where a link leads: another Assertion's page, or nowhere for an Observation (it has no page yet). */
export function linkHref(incident: string, link: Link): string | null {
    return link.kind === 'assertion' ? assertionHref(incident, link.target_reference) : null;
}

/** The note on a link whose target Assertion has been revised since the link was made. */
export function staleLinkNote(link: Link): string | null {
    if (
        link.kind !== 'assertion' ||
        link.target_is_current !== false ||
        link.revision_number === null
    ) {
        return null;
    }
    return `Made against Revision ${link.revision_number}; ${link.target_reference} has since been revised`;
}
