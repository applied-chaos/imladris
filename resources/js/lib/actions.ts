import type { Tone } from '@/components/ui/Badge.vue';
import type { IconId } from '@/components/ui/icons';
import { formatInterval } from '@/lib/format';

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

export const statusIcons: Partial<Record<App.Actions.ActionStatus, IconId>> = {
    planned: 'clock',
    cancelled: 'x',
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
    return formatInterval(
        { earliest: action.occurred_earliest, latest: action.occurred_latest },
        { unknown: action.source_timestamp ?? 'Time unknown', openEnded: true },
    );
}
