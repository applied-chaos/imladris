export type ActionStatus = App.Actions.ActionStatus;
export type ActionRelation = App.Actions.ActionRelation;

export const statusOrder: ActionStatus[] = ['planned', 'in_progress', 'done', 'abandoned'];

export const statusHint: Record<ActionStatus, string> = {
    planned: 'Agreed or proposed, not started. Needs no Evidence.',
    in_progress: 'Under way. Needs no Evidence.',
    done: 'It happened. Cite Evidence of the act, or it stays Unsupported.',
    abandoned: 'Dropped. Kept for the record.',
};

export const relationLabel: Record<ActionRelation, string> = {
    mitigates: 'Mitigates',
    remediates: 'Remediates',
};

export const relationHint: Record<ActionRelation, string> = {
    mitigates: 'Reduces the risk of an Exposure, Vulnerability or Attack Pattern.',
    remediates: 'Removes or restores: a Host, User Account, Exposure or Vulnerability.',
};

/** What each relation may target, mirroring `App\Actions\ActionRelation`; the server still decides. */
export const targetKinds: Record<
    ActionRelation,
    { observation: string[]; reference: App.ReferenceData.RefKind[] }
> = {
    mitigates: { observation: ['exposure'], reference: ['vulnerability', 'attack_pattern'] },
    remediates: {
        observation: ['exposure', 'host', 'user_account'],
        reference: ['vulnerability'],
    },
};

/** Observation kinds with an Actions panel: the kinds an action can remediate. */
export const panelKinds: readonly string[] = ['host', 'user_account', 'exposure'];

/** The relation a panel's "Add action" link starts with: Exposures are mitigated or remediated, assets remediated. */
export function defaultRelation(): ActionRelation {
    return 'remediates';
}

export interface TargetDraft {
    relation: ActionRelation;
    code: string;
    name: string;
}

export function targetKey(target: Pick<TargetDraft, 'relation' | 'code'>): string {
    return `${target.relation}:${target.code.toUpperCase()}`;
}

export function addTarget(list: TargetDraft[], next: TargetDraft): TargetDraft[] {
    return list.some((t) => targetKey(t) === targetKey(next)) ? list : [...list, next];
}

export function fromTargetData(target: App.Data.ActionTargetData): TargetDraft {
    return { relation: target.relation, code: target.code, name: target.name };
}

export interface ActionFilter {
    status: ActionStatus | '';
    owner: string;
    query: string;
    overdue: boolean;
}

export function filterActions(
    items: App.Data.CourseOfActionData[],
    f: ActionFilter,
): App.Data.CourseOfActionData[] {
    const q = f.query.trim().toLowerCase();
    return items.filter(
        (a) =>
            (f.status === '' || a.status === f.status) &&
            (f.owner === '' || (f.owner === '-' ? a.owner === null : a.owner === f.owner)) &&
            (!f.overdue || a.overdue) &&
            (q === '' ||
                a.code.toLowerCase().includes(q) ||
                a.name.toLowerCase().includes(q) ||
                a.targets.some((t) => `${t.code} ${t.name}`.toLowerCase().includes(q))),
    );
}

/** Actions whose targets include `code`, for the panel on a Host, User Account or Exposure. */
export function actionsFor(
    items: App.Data.CourseOfActionData[],
    code: string,
): App.Data.CourseOfActionData[] {
    return items.filter((a) => a.targets.some((t) => t.code === code));
}

/** Due date as shown: the date, plus whether it has passed while the action is still open. */
export function dueText(action: Pick<App.Data.CourseOfActionData, 'due' | 'overdue'>): string {
    if (action.due === null) {
        return 'No due date';
    }
    return action.overdue ? `${action.due}, overdue` : action.due;
}

/** `datetime-local` text (browser local time) as the UTC timestamp the API takes; null when empty or invalid. */
export function doneAtToUtc(local: string): string | null {
    if (local.trim() === '') {
        return null;
    }
    const at = new Date(local);
    return Number.isNaN(at.getTime()) ? null : at.toISOString();
}

/** Field errors for one picked target, from `targets.N.code` / `targets.N.relation` keys. */
export function targetErrors(errors: Record<string, string[]>): Map<number, string> {
    const out = new Map<number, string>();
    for (const [key, messages] of Object.entries(errors)) {
        const at = /^targets\.(\d+)\./.exec(key)?.[1];
        const first = messages[0];
        if (at !== undefined && first !== undefined && !out.has(Number(at))) {
            out.set(Number(at), first);
        }
    }
    return out;
}

/** Which optional groups of the form start open: only those that already hold something or failed. */
export interface Disclosed {
    owner: boolean;
    description: boolean;
    more: boolean;
}

export function disclosed(
    values: {
        owner: string;
        due: string;
        doneAt: string;
        description: string;
        confidence: number | null;
    },
    errors: Record<string, string[]>,
): Disclosed {
    const failed = (...keys: string[]): boolean => keys.some((k) => errors[k] !== undefined);
    return {
        owner:
            values.owner !== '' ||
            values.due !== '' ||
            values.doneAt !== '' ||
            failed('owner', 'due', 'done_at'),
        description: values.description !== '' || failed('description'),
        more: values.confidence !== null || failed('confidence'),
    };
}
