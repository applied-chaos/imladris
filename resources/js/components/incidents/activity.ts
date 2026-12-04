import type { IconId } from '@/components/ui/icons';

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
    return entry.action === 'created' ? 'plus' : entry.action === 'deleted' ? 'trash' : 'pencil';
}
