import type { Tone } from '@/components/ui/Badge.vue';

type State = App.Evidence.EvidenceState;

export const stateLabels: Record<State, string> = {
    registered: 'Registered',
    uploading: 'Uploading',
    verifying: 'Verifying',
    stored: 'Stored',
    failed: 'Failed',
};

export const stateTones: Record<State, Tone> = {
    registered: 'plain',
    uploading: 'info',
    verifying: 'info',
    stored: 'ok',
    failed: 'bad',
};

export function isFinal(state: State): boolean {
    return state === 'stored' || state === 'failed';
}

export function shortDigest(digest: string | null): string {
    return digest === null ? '-' : `${digest.slice(0, 12)}…`;
}

/** What the digests say: `pending` until the server has hashed the bytes. */
export function integrity(item: App.Data.EvidenceItemData): 'verified' | 'mismatch' | 'pending' {
    if (item.state === 'stored') {
        return item.stored_sha256 === item.claimed_sha256 && item.stored_size === item.claimed_size
            ? 'verified'
            : 'mismatch';
    }
    return item.state === 'failed' ? 'mismatch' : 'pending';
}

export function registerCommand(incident: string): string {
    return `imladris evidence upload ${incident} <file> --source <host> --collector <you> --acquired-at <time>`;
}
