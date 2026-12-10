import type { Tone } from '@/components/ui/Badge.vue';
import type { IconId } from '@/components/ui/icons';

type Disposition = App.Reviews.Disposition;
type Status = App.Reviews.ReviewStatus;
type Decision = App.Reviews.ReviewDecision;
type Change = App.Data.SupportChangeData;

export const dispositionLabels: Record<Disposition, string> = {
    proposed: 'Proposed',
    accepted: 'Accepted',
    disputed: 'Disputed',
    refuted: 'Refuted',
    superseded: 'Superseded',
    withdrawn: 'Withdrawn',
};

export const dispositionTones: Record<Disposition, Tone> = {
    proposed: 'proposed',
    accepted: 'ok',
    disputed: 'warn',
    refuted: 'bad',
    superseded: 'plain',
    withdrawn: 'bad',
};

export const dispositionIcons: Partial<Record<Disposition, IconId>> = { superseded: 's-cycle' };

export const statusLabels: Record<Status, string> = {
    unreviewed: 'Unreviewed',
    reviewed: 'Reviewed',
    stale: 'Stale',
};

export const statusTones: Record<Status, Tone> = {
    unreviewed: 'proposed',
    reviewed: 'ok',
    stale: 'warn',
};

export const decisionLabels: Record<Decision, string> = {
    accept: 'Accept',
    dispute: 'Dispute',
    refute: 'Refute',
    supersede: 'Supersede',
};

export const decisionHints: Record<Decision, string> = {
    accept: 'You are satisfied the claim is supported. Acceptance is not proof.',
    dispute: 'The claim is contested or the support is thin.',
    refute: 'The claim is wrong. Assertions that depend on it become stale.',
    supersede: 'Another Assertion replaces this one.',
};

export const decisions = Object.keys(decisionLabels) as Decision[];

export const changeLabels: Record<App.Reviews.SupportChangeKind, string> = {
    retraction: 'Observation retracted',
    clock_skew: 'Clock-skew correction',
    refutation: 'Assertion refuted',
    purge: 'Support purged',
};

/** Why an Assertion is stale: the changes that came after its latest Review. */
export function changesAfterReview(changes: Change[]): Change[] {
    return changes.filter((change) => change.after_review);
}

/** The one-line summary of what lies behind an Assertion that a Reviewer should know, or null when nothing. */
export function changeSummary(changes: Change[]): string | null {
    const first = changesAfterReview(changes)[0] ?? changes[0];
    if (first === undefined) {
        return null;
    }
    const more = changes.length > 1 ? ` (and ${changes.length - 1} more)` : '';
    return `${changeLabels[first.kind]}: ${first.reference}, ${first.detail}${more}`;
}

export function supportText(support: App.Data.IndependentSupportData): string {
    const objects = `${support.evidence_objects} distinct Evidence Object${support.evidence_objects === 1 ? '' : 's'}`;
    return `${objects} behind ${support.supporting_observations} supporting Observation${support.supporting_observations === 1 ? '' : 's'}`;
}

export const singleSourceWarning =
    'High confidence rests on one Evidence Object or fewer. Repeating one source adds nothing.';

export function reviewQueueHref(incident: string): string {
    return `/incidents/${incident}/review`;
}
