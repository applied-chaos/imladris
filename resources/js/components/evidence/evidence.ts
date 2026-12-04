import type { IconId } from '@/components/ui/icons';

export type EvidenceView = App.Data.EvidenceData | App.Data.RestrictedEvidenceData;

export function isFull(item: EvidenceView): item is App.Data.EvidenceData {
    return item.view === 'full';
}

export const typeLabel = (type: App.Evidence.EvidenceType): string => {
    const text = type.replaceAll('_', ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
};

const EVIDENCE_TYPES = [
    'file',
    'log_extract',
    'command_output',
    'screenshot',
    'written_observation',
] as const satisfies readonly App.Evidence.EvidenceType[];

export const typeOptions: { value: App.Evidence.EvidenceType; label: string }[] =
    EVIDENCE_TYPES.map((value) => ({ value, label: typeLabel(value) }));

export const isRestricted = (item: EvidenceView): boolean => !isFull(item) || item.restricted;

export const collectionMethods = [
    'Disk or memory image',
    'Log export from appliance',
    'Exported with a command',
    'Screen capture',
    'Other (describe in Source)',
] as const;

/** `2026-12-03 07:30` or ISO-like text typed as UTC to the offset-carrying ISO string the API requires; null when unreadable. */
export function toUtcIso(text: string): string | null {
    const match = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(?::(\d{2}))?Z?$/.exec(text.trim());
    if (match === null) {
        return null;
    }
    const iso = `${match[1]}T${match[2]}:${match[3] ?? '00'}Z`;
    return Number.isNaN(new Date(iso).getTime()) ? null : iso;
}

export const custodyIcons: Record<App.Evidence.CustodyAction, IconId> = {
    collected: 'fingerprint',
    accessed: 'eye',
    transferred: 'arrow-right',
    exported: 'export',
    verified: 'check',
    restriction_changed: 'lock',
    redaction_created: 'scissors',
};

/** Custody numbers missing from what a restricted viewer sees, for the "not shown to you" footnote. */
export function hiddenNumbers(entries: { number: number }[]): number[] {
    const seen = new Set(entries.map((entry) => entry.number));
    const last = Math.max(0, ...seen);
    return Array.from({ length: last }, (_, i) => i + 1).filter((n) => !seen.has(n));
}
