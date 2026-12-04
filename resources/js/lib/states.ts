import type { IconId } from '@/components/ui/icons';

export type Tone = 'ok' | 'warn' | 'bad' | 'info' | 'accent' | 'plain' | 'proposed';

export interface BadgeSpec {
    tone: Tone;
    icon: IconId;
    label: string;
}

/** One table per state vocabulary; the badge components only look up here (DESIGN.md component mapping). */
export const incidentStatus: Record<App.Incidents.IncidentStatus, BadgeSpec> = {
    open: { tone: 'bad', icon: 'alert-octagon', label: 'Open' },
    contained: { tone: 'warn', icon: 'shield', label: 'Contained' },
    eradicated: { tone: 'info', icon: 'check', label: 'Eradicated' },
    recovered: { tone: 'ok', icon: 's-supported', label: 'Recovered' },
    closed: { tone: 'plain', icon: 'archive', label: 'Closed' },
};

export const supportState: Record<'supported' | 'unsupported' | 'refuted' | 'cycle', BadgeSpec> = {
    supported: { tone: 'ok', icon: 's-supported', label: 'Supported' },
    unsupported: { tone: 'warn', icon: 's-unsupported', label: 'Unsupported' },
    refuted: { tone: 'bad', icon: 's-refuted', label: 'Refuted' },
    cycle: { tone: 'warn', icon: 's-cycle', label: 'Cycle' },
};

export const reviewState: Record<'accepted' | 'proposed' | 'rejected', BadgeSpec> = {
    accepted: { tone: 'ok', icon: 's-accepted', label: 'Accepted' },
    proposed: { tone: 'proposed', icon: 's-proposed', label: 'Proposed' },
    rejected: { tone: 'bad', icon: 's-rejected', label: 'Rejected' },
};

export const stance: Record<'supports' | 'refutes' | 'context', BadgeSpec> = {
    supports: { tone: 'ok', icon: 'st-supports', label: 'Supports' },
    refutes: { tone: 'bad', icon: 'st-refutes', label: 'Refutes' },
    context: { tone: 'plain', icon: 'st-context', label: 'Context' },
};

export const verdict: Record<'malicious' | 'suspicious' | 'benign' | 'unknown', BadgeSpec> = {
    malicious: { tone: 'bad', icon: 'v-malicious', label: 'Malicious' },
    suspicious: { tone: 'warn', icon: 'v-suspicious', label: 'Suspicious' },
    benign: { tone: 'ok', icon: 'v-benign', label: 'Benign' },
    unknown: { tone: 'plain', icon: 'v-unknown', label: 'Unknown' },
};

export const job: Record<'queued' | 'running' | 'succeeded' | 'failed' | 'rolled_back', BadgeSpec> =
    {
        queued: { tone: 'plain', icon: 'clock', label: 'Queued' },
        running: { tone: 'info', icon: 'loader', label: 'Running' },
        succeeded: { tone: 'ok', icon: 'check', label: 'Succeeded' },
        failed: { tone: 'bad', icon: 's-refuted', label: 'Failed' },
        rolled_back: { tone: 'plain', icon: 'undo', label: 'Rolled back' },
    };

export const evidenceStatus: Record<'registered' | 'pending' | 'failed' | 'restricted', BadgeSpec> =
    {
        registered: { tone: 'ok', icon: 'fingerprint', label: 'Registered' },
        pending: { tone: 'plain', icon: 'clock', label: 'Pending' },
        failed: { tone: 'bad', icon: 's-refuted', label: 'Failed' },
        restricted: { tone: 'info', icon: 'lock', label: 'Restricted' },
    };

export const tokenStatus: Record<App.Agents.AgentTokenStatus, BadgeSpec> = {
    active: { tone: 'ok', icon: 'check', label: 'Active' },
    revoked: { tone: 'plain', icon: 'x', label: 'Revoked' },
    expired: { tone: 'warn', icon: 'clock', label: 'Expired' },
};
