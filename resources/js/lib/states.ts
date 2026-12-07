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

export const actorSide: Record<App.Timeline.ActorSide, BadgeSpec> = {
    attacker: { tone: 'bad', icon: 'alert-octagon', label: 'Attacker' },
    responder: { tone: 'info', icon: 'shield', label: 'Responder' },
    other: { tone: 'plain', icon: 'user', label: 'Other' },
    unknown: { tone: 'proposed', icon: 'help', label: 'Unknown' },
};

export const actionStatus: Record<App.Actions.ActionStatus, BadgeSpec> = {
    planned: { tone: 'plain', icon: 'calendar', label: 'Planned' },
    in_progress: { tone: 'info', icon: 'loader', label: 'In progress' },
    done: { tone: 'ok', icon: 'check', label: 'Done' },
    abandoned: { tone: 'plain', icon: 'x', label: 'Abandoned' },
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

/** Keys of a state table in declaration order, typed as the table's own union. */
export function statesOf<T extends Record<string, BadgeSpec>>(table: T): (keyof T & string)[] {
    return Object.keys(table).filter((key): key is keyof T & string => key in table);
}

/** The Overview's "Needs attention" kinds, keyed by the generated enum. */
export const attentionKind: Record<App.Data.AttentionKind, BadgeSpec & { action: string }> = {
    finding_unsupported: {
        tone: 'warn',
        icon: 's-unsupported',
        label: 'Unsupported Finding',
        action: 'Open',
    },
    finding_refuted: { tone: 'bad', icon: 's-refuted', label: 'Refuted Finding', action: 'Open' },
    evidence_pending: {
        tone: 'info',
        icon: 'clock',
        label: 'Pending Evidence',
        action: 'View Evidence',
    },
    token_expiring: { tone: 'warn', icon: 'key', label: 'Token expiring', action: 'Manage tokens' },
};

export const purgeState: Record<'not_yet' | 'eligible' | 'removing' | 'purged', BadgeSpec> = {
    not_yet: { tone: 'plain', icon: 'clock', label: 'Not yet' },
    eligible: { tone: 'warn', icon: 'alert', label: 'Eligible' },
    removing: { tone: 'info', icon: 'loader', label: 'Removing stored objects' },
    purged: { tone: 'ok', icon: 'check', label: 'Purged' },
};

export const categoryStatus: Record<'active' | 'retired', BadgeSpec> = {
    active: { tone: 'ok', icon: 'check', label: 'Active' },
    retired: { tone: 'plain', icon: 'archive', label: 'Retired' },
};

export const hashCheck: Record<'verifying' | 'awaiting', BadgeSpec> = {
    verifying: { tone: 'info', icon: 'clock', label: 'Verifying hash' },
    awaiting: { tone: 'info', icon: 'clock', label: 'Awaiting verification' },
};

export const importOutcome: Record<'created' | 'matched' | 'rolled_back', BadgeSpec> = {
    created: { tone: 'ok', icon: 'plus', label: 'Created' },
    matched: { tone: 'plain', icon: 'link', label: 'Matched' },
    rolled_back: { tone: 'plain', icon: 'undo', label: 'Rolled back' },
};
