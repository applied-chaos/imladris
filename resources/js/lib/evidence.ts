import type { Tone } from '@/components/ui/Badge.vue';
import type { IconId } from '@/components/ui/icons';

type State = App.Evidence.EvidenceState;

export const stateLabels: Record<State, string> = {
    registered: 'Registered',
    uploading: 'Uploading',
    verifying: 'Verifying',
    stored: 'Stored',
    failed: 'Failed',
    purged: 'Purged',
};

export const stateTones: Record<State, Tone> = {
    registered: 'plain',
    uploading: 'info',
    verifying: 'info',
    stored: 'ok',
    failed: 'bad',
    purged: 'plain',
};

export const stateIcons: Partial<Record<State, IconId>> = { registered: 'clock', purged: 'trash' };

export function isFinal(state: State): boolean {
    return state === 'stored' || state === 'failed' || state === 'purged';
}

export function shortDigest(digest: string | null): string {
    return digest === null ? '-' : `${digest.slice(0, 12)}…`;
}

/** What the digests say: `pending` until the server has hashed the bytes, `withheld` when the viewer may not see the digests. */
export function integrity(
    item: App.Data.EvidenceItemData,
): 'verified' | 'mismatch' | 'pending' | 'withheld' {
    if (item.state === 'stored') {
        if (item.metadata_withheld) {
            return 'withheld';
        }
        return item.stored_sha256 === item.claimed_sha256 && item.stored_size === item.claimed_size
            ? 'verified'
            : 'mismatch';
    }
    return item.state === 'failed' ? 'mismatch' : 'pending';
}

export function registerCommand(incident: string): string {
    return `imladris evidence upload ${incident} <file> --source <host> --collector <you> --acquired-at <time>`;
}

export const sensitivityLabels: Record<App.Evidence.Sensitivity, string> = {
    standard: 'Standard',
    restricted: 'Restricted',
};

export type RangeKind = 'bytes' | 'lines';

export interface CitedRange {
    kind: RangeKind;
    first: number;
    last: number;
}

/** An Evidence Reference such as `lines:10-20`; null for anything else, including records, which have no raw bytes to open. */
export function parseRange(text: string): CitedRange | null {
    const match = /^(bytes|lines):(\d{1,15})-(\d{1,15})$/.exec(text.trim());
    if (match === null) {
        return null;
    }
    const kind = match[1] === 'bytes' ? 'bytes' : 'lines';
    const first = Number(match[2]);
    const last = Number(match[3]);
    return first <= last && (kind === 'bytes' || first >= 1) ? { kind, first, last } : null;
}

export function contentUrl(incident: string, item: string, range: CitedRange): string {
    return `/api/v1/incidents/${incident}/evidence/${item}/content?${range.kind}=${range.first}-${range.last}`;
}
