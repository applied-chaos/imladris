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

/** A branch is sound when it ends in Evidence, or every counted child is sound; this mirrors the server's walk only to pick an icon. */
export function isSound(node: SupportNode): boolean {
    if (node.end !== null) {
        return node.end === 'evidence';
    }
    const counted = node.children.filter((child) => child.counted);
    return counted.length > 0 && counted.every(isSound);
}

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
            return isSound(node)
                ? { icon: 's-supported', tone: 'ok', text: kindLabel[node.kind], proposed: false }
                : {
                      icon: 's-unsupported',
                      tone: 'warn',
                      text: kindLabel[node.kind],
                      proposed: false,
                  };
    }
}

export const confidenceScore = { none: 0, low: 15, med: 50, high: 85 } as const;

/** Codes (`RL-038`, `EVT-113`) found in a sentence, in order. */
export function codesIn(text: string): string[] {
    return text.match(/\b[A-Z]{2,3}-\d+\b/g) ?? [];
}

export const observationKindLabel: Record<App.Observations.Kind, string> = {
    host: 'Host',
    ip_address: 'IP Address',
    domain_name: 'Domain Name',
    network: 'Network',
    service: 'Service',
    file: 'File',
    user_account: 'User Account',
    identity: 'Identity',
    threat_actor: 'Threat Actor',
    exposure: 'Exposure',
};
