import type { IconId } from '@/components/ui/icons';

export type EvidenceView = App.Data.EvidenceData | App.Data.RestrictedEvidenceData;

export function isFull(item: EvidenceView): item is App.Data.EvidenceData {
    return item.view === 'full';
}

export function formatBytes(bytes: number): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = bytes;
    let unit = 0;
    while (value >= 1000 && unit < units.length - 1) {
        value /= 1000;
        unit += 1;
    }
    return unit === 0
        ? `${bytes} B`
        : `${value >= 100 ? Math.round(value) : value.toFixed(1)} ${units[unit]}`;
}

export const typeLabel = (type: App.Evidence.EvidenceType): string => type.replaceAll('_', ' ');

export const typeOptions: { value: App.Evidence.EvidenceType; label: string }[] = [
    { value: 'file', label: 'file' },
    { value: 'log_extract', label: 'log extract' },
    { value: 'command_output', label: 'command output' },
    { value: 'screenshot', label: 'screenshot' },
    { value: 'written_observation', label: 'written observation' },
];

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

const TLP_ORDER = ['CLEAR', 'GREEN', 'AMBER', 'AMBER+STRICT', 'RED'] as const;
const PAP_ORDER = ['CLEAR', 'GREEN', 'AMBER', 'RED'] as const;

/** Markings a person may pick: any when they may loosen, otherwise the Incident default or stricter. */
export function markingChoices<T extends string>(
    order: readonly T[],
    current: T,
    mayLoosen: boolean,
): T[] {
    const from = mayLoosen ? 0 : order.indexOf(current);
    return order.slice(Math.max(from, 0));
}
export const tlpChoices = (current: App.Records.Tlp, mayLoosen: boolean) =>
    markingChoices(TLP_ORDER, current, mayLoosen);
export const papChoices = (current: App.Records.Pap, mayLoosen: boolean) =>
    markingChoices(PAP_ORDER, current, mayLoosen);

/** Custody numbers missing from what a restricted viewer sees, for the "not shown to you" footnote. */
export function hiddenNumbers(entries: { number: number }[]): number[] {
    const seen = new Set(entries.map((entry) => entry.number));
    const last = Math.max(0, ...seen);
    return Array.from({ length: last }, (_, i) => i + 1).filter((n) => !seen.has(n));
}
