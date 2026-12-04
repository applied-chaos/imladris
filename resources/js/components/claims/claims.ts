import type { IconId } from '@/components/ui/icons';

export type NodeKind = App.Findings.Support.NodeKind;
export type SupportNode = App.Data.SupportNodeData;

export const kindLabel: Record<NodeKind | App.Review.ReviewKind, string> = {
    evidence: 'Evidence',
    relationship: 'Relationship',
    finding: 'Finding',
    observation: 'Observation',
    verdict: 'Verdict',
    reference_link: 'Reference Link',
    event: 'Event',
    clock_skew: 'Clock Skew',
};

export interface NodeLook {
    icon: IconId;
    tone: 'ok' | 'warn' | 'bad' | 'muted';
    text: string;
    proposed: boolean;
}

/** Icon, colour and words for a node of the support chain; state is never colour alone. */
export function nodeLook(node: SupportNode): NodeLook {
    switch (node.end) {
        case 'evidence':
            return { icon: 's-supported', tone: 'ok', text: 'Evidence', proposed: false };
        case 'no_evidence':
            return {
                icon: 's-unsupported',
                tone: 'warn',
                text: `${kindLabel[node.kind]}, no Evidence`,
                proposed: false,
            };
        case 'proposed':
            return {
                icon: 's-proposed',
                tone: 'muted',
                text: 'Proposed, not counted',
                proposed: true,
            };
        case 'rejected':
            return { icon: 's-rejected', tone: 'bad', text: 'Rejected', proposed: false };
        case 'cycle':
            return { icon: 's-cycle', tone: 'warn', text: 'Cycle', proposed: false };
        case null:
            // A claim in the middle of a chain: the server judges the chain, the leaves carry the state.
            return {
                icon: 'st-context',
                tone: 'muted',
                text: kindLabel[node.kind],
                proposed: false,
            };
    }
}

/** Review Kinds in queue order; keyed by the generated union so a new Kind cannot be missed here. */
const reviewKindOrder: Record<App.Review.ReviewKind, null> = {
    finding: null,
    relationship: null,
    verdict: null,
    reference_link: null,
    observation: null,
    event: null,
    clock_skew: null,
};
export const reviewKinds = Object.keys(reviewKindOrder) as App.Review.ReviewKind[];

/** Codes (`RL-038`, `EVT-113`) found in a sentence, in order. */
export function codesIn(text: string): string[] {
    return text.match(/\b[A-Z]{2,3}-\d+\b/g) ?? [];
}

export type SupportFilter = keyof App.Data.FindingCountsData;

/** Every Support filter with its label; keyed by the generated counts so a new count cannot be missed. */
export const supportFilterLabel: Record<SupportFilter, string> = {
    all: 'All',
    supported: 'Supported',
    unsupported: 'Unsupported',
    refuted: 'Refuted',
    cycle: 'Cycle',
};

export const supportFilters = Object.keys(supportFilterLabel) as SupportFilter[];

export function isSupportFilter(value: string | null): value is SupportFilter {
    return value !== null && value in supportFilterLabel;
}

/** The Support key the list and header use: a Finding whose only break is a cycle shows as Cycle. */
export function findingSupportKey(
    f: Pick<App.Data.FindingData, 'state' | 'problems'>,
): App.Findings.Support.SupportState | 'cycle' {
    const onlyCycle = f.problems.length > 0 && f.problems.every((p) => p === 'cycle');
    return f.state === 'unsupported' && onlyCycle ? 'cycle' : f.state;
}
