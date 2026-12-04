import type { IconId } from '@/components/ui/icons';
import { incidentStatus } from '@/lib/states';

type Status = App.Incidents.IncidentStatus;

export const statusOrder: Status[] = ['open', 'contained', 'eradicated', 'recovered', 'closed'];

export function asStatus(value: unknown): Status | null {
    return statusOrder.find((status) => status === value) ?? null;
}

export const statusHint: Record<Status, string> = {
    open: 'Active response under way.',
    contained: 'Spread stopped, attacker still present or unproven gone.',
    eradicated: 'Attacker access and malware removed.',
    recovered: 'Systems restored and monitored.',
    closed: 'Read-only; starts a Retention Period.',
};

export function statusIcon(status: Status): IconId {
    return incidentStatus[status].icon;
}

/** The date a Retention Period of `years` ends when it starts at `from`, as the server counts it (no overflow past month end). */
export function retentionEnds(from: Date, years: number): string {
    const year = from.getUTCFullYear() + years;
    const month = from.getUTCMonth();
    const last = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    return new Date(Date.UTC(year, month, Math.min(from.getUTCDate(), last)))
        .toISOString()
        .slice(0, 10);
}

export function yearsLabel(years: number): string {
    return years === 1 ? '1 year' : `${years} years`;
}
