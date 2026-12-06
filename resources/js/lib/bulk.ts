import { ApiError } from '@/lib/api';
import { parseFilter, serialiseText } from '@/lib/filter';
import { errorMessage } from '@/lib/format';

export const BULK_MAX = 500;

export interface ListScope {
    filter: string;
    q: string;
    kind: string | null;
    review_state: string | null;
    verdict: string | null;
    show_merged: boolean;
}

/** The page's separate controls folded into the one filter string the bulk API reads, so "all matching" means what the list shows. */
export function scopeFilter(scope: ListScope): string {
    const has = (field: string): boolean =>
        parseFilter(scope.filter).terms.some((t) => t.field === field);
    const parts = scope.filter === '' ? [] : [scope.filter];
    if (scope.kind !== null && !has('kind')) {
        parts.push(`kind:${scope.kind}`);
    }
    if (scope.review_state !== null && !has('state')) {
        parts.push(`state:${scope.review_state}`);
    }
    if (scope.verdict !== null && !has('verdict')) {
        parts.push(`verdict:${scope.verdict}`);
    }
    if (scope.show_merged && !has('merged')) {
        parts.push('merged:include');
    }
    if (scope.q !== '') {
        parts.push(serialiseText(scope.q));
    }
    return parts.join(' ');
}

export interface Selection {
    codes: ReadonlySet<string>;
    allMatching: boolean;
}

export const emptySelection: Selection = { codes: new Set(), allMatching: false };

export function togglePage(selection: Selection, pageCodes: readonly string[]): Selection {
    const all = pageCodes.length > 0 && pageCodes.every((c) => selection.codes.has(c));
    return { codes: all ? new Set() : new Set(pageCodes), allMatching: false };
}

export function toggleOne(selection: Selection, code: string): Selection {
    const codes = new Set(selection.codes);
    if (!codes.delete(code)) {
        codes.add(code);
    }
    return { codes, allMatching: false };
}

export function pageSelected(selection: Selection, pageCodes: readonly string[]): boolean {
    return pageCodes.length > 0 && pageCodes.every((c) => selection.codes.has(c));
}

/** Offer "all matching" once the whole page is ticked and more rows match than the page shows. */
export function canOfferAll(
    selection: Selection,
    pageCodes: readonly string[],
    total: number,
): boolean {
    return !selection.allMatching && pageSelected(selection, pageCodes) && total > pageCodes.length;
}

export function selectionCount(selection: Selection, total: number): number {
    return selection.allMatching ? total : selection.codes.size;
}

export type BulkTarget =
    | { type: 'observations'; codes: string[] }
    | { type: 'observations'; filter: string };

export function target(selection: Selection, filter: string): BulkTarget {
    return selection.allMatching
        ? { type: 'observations', filter }
        : { type: 'observations', codes: [...selection.codes] };
}

export interface CodesTarget {
    codes: string[];
}

/** Mixed-type selections send codes only; the server derives each record's type from its code. */
export function codesTarget(selection: Selection): CodesTarget {
    return { codes: [...selection.codes] };
}

export function tagBody(
    t: BulkTarget | CodesTarget,
    action: 'add' | 'remove',
    name: string,
    color: App.Tags.TagColour | null,
) {
    return { ...t, action, name, ...(action === 'add' && color !== null ? { color } : {}) };
}

export function categoryBody(t: BulkTarget | CodesTarget, category: string | null) {
    return { ...t, category };
}

export function resultMessage(result: App.Data.BulkResultData): string {
    return `${result.changed} changed, ${result.skipped} skipped`;
}

/** Kinds of the selected rows (null when the selection is every match, whose kinds are unknown unless one kind is filtered). */
export function commonKind(
    rows: readonly { code: string; kind: string }[],
    selection: Selection,
): string | null {
    const kinds = new Set(rows.filter((r) => selection.codes.has(r.code)).map((r) => r.kind));
    return kinds.size === 1 ? ([...kinds][0] ?? null) : null;
}

/** The first validation message the bulk API gave (the 500-record limit is on `codes`), else the error text. */
export function bulkFailure(error: unknown): string {
    if (error instanceof ApiError && error.status === 422) {
        const errors = error.errors;
        return (
            errors.codes?.[0] ??
            errors.filter?.[0] ??
            errors.type?.[0] ??
            Object.values(errors)[0]?.[0] ??
            error.message
        );
    }
    return errorMessage(error);
}
