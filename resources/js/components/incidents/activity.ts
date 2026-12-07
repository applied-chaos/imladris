import type { IconId } from '@/components/ui/icons';
import { formatUtc } from '@/lib/format';

/** Entries arrive newest first; an entry on the same UTC day as the one above shows only its time. */
export function activityTimes(isoTimes: string[]): string[] {
    return isoTimes.map((iso, index) => {
        const stamp = formatUtc(iso);
        const above = index > 0 ? formatUtc(isoTimes[index - 1] ?? '') : null;
        return above !== null && above.slice(0, 10) === stamp.slice(0, 10)
            ? `${stamp.slice(11)} UTC`
            : `${stamp} UTC`;
    });
}

const labels: Record<string, string> = {
    incidents: 'Incident',
    incident_members: 'Member',
    agent_tokens: 'Agent token',
    evidence: 'Evidence',
    observations: 'Observation',
    findings: 'Finding',
    events: 'Event',
};

const pluralLabels: Record<string, string> = {
    incidents: 'Incidents',
    incident_members: 'Members',
    agent_tokens: 'Agent tokens',
    evidence: 'Evidence items',
    observations: 'Observations',
    findings: 'Findings',
    events: 'Events',
    relationships: 'Relationships',
    verdicts: 'Verdicts',
    reference_links: 'Reference Links',
    clock_skews: 'Clock Skews',
    course_of_actions: 'Courses of Action',
    indicators: 'Indicators',
    imports: 'Imports',
};

export function entityLabel(entity: string): string {
    return labels[entity] ?? entity.replace(/_/g, ' ').replace(/s$/, '');
}

export type ActivitySummary = { code: string | null; label: string | null; text: string };

/** One feed line: a code for a single record, else a count of records. */
export function activitySummary(entry: App.Data.ActivityData): ActivitySummary {
    const verb = actionVerb[entry.action];
    if (entry.records > 1) {
        return {
            code: null,
            label: `${entry.records} ${pluralLabels[entry.entity_type] ?? `${entityLabel(entry.entity_type)}s`}`,
            text: verb,
        };
    }
    return {
        code: entry.code,
        label: entry.code === null ? entityLabel(entry.entity_type) : null,
        text: entry.count > 1 ? `${verb} ${entry.count} times` : verb,
    };
}

export function activityIcon(entry: App.Data.ActivityData): IconId {
    if (entry.author_kind === 'agent') {
        return 'agent';
    }
    return actionIcon[entry.action];
}

export const actionVerb: Record<App.Records.AuditAction, string> = {
    created: 'created',
    updated: 'updated',
    deleted: 'deleted',
};

const actionIcon: Record<App.Records.AuditAction, IconId> = {
    created: 'plus',
    updated: 'pencil',
    deleted: 'trash',
};
