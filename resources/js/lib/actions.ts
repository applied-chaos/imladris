import type { Tone } from '@/components/ui/Badge.vue';
import { formatUtc } from '@/lib/format';

export const statusLabels: Record<App.Actions.ActionStatus, string> = {
    planned: 'Planned',
    attempted: 'Attempted',
    completed: 'Completed',
    verified: 'Verified',
    failed: 'Failed',
    cancelled: 'Cancelled',
};

export const statusTones: Record<App.Actions.ActionStatus, Tone> = {
    planned: 'plain',
    attempted: 'info',
    completed: 'accent',
    verified: 'ok',
    failed: 'bad',
    cancelled: 'plain',
};

export const purposeLabels: Record<App.Actions.ActionPurpose, string> = {
    containment: 'Containment',
    remediation: 'Remediation',
    investigation: 'Investigation',
    other: 'Other',
};

/** The time staff gave for an Action, never filled in when unknown; the original wording when there is no interval. */
export function actionTimeText(
    action: Pick<App.Data.ActionData, 'occurred_earliest' | 'occurred_latest' | 'source_timestamp'>,
): string {
    const { occurred_earliest: earliest, occurred_latest: latest, source_timestamp: text } = action;
    if (earliest === null && latest === null) {
        return text ?? 'Time unknown';
    }
    if (earliest === latest && earliest !== null) {
        return formatUtc(earliest);
    }
    return `${earliest === null ? '…' : formatUtc(earliest)} to ${latest === null ? '…' : formatUtc(latest)}`;
}
