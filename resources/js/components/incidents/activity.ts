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

export function entityLabel(entity: string): string {
    return labels[entity] ?? entity.replace(/_/g, ' ').replace(/s$/, '');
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
