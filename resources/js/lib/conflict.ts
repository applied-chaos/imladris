/** Pure helpers behind ConflictDialog: which fields collided and what a reapply produces (ADR 0002 versions, 409 `Stale*`). */

export type ConflictValue = string | number | boolean | null | readonly string[];

/** Lists (tags) are equal when they hold the same items in the same order; everything else by `===`. */
export function sameValue(a: ConflictValue, b: ConflictValue): boolean {
    if (Array.isArray(a) && Array.isArray(b)) {
        return a.length === b.length && a.every((item, index) => item === b[index]);
    }
    return a === b;
}

export interface ConflictField<K extends string = string> {
    key: K;
    label: string;
    /** `long` fields (narratives) wrap; `scalar` fields stay on one line. */
    kind?: 'long' | 'scalar';
    /** How to print a value; defaults to `String`, null prints as a dash. */
    format?: (value: ConflictValue) => string;
}

export type FieldStatus = 'both' | 'mine' | 'theirs' | 'same';

export interface ConflictRow<K extends string = string> {
    field: ConflictField<K>;
    base: ConflictValue;
    mine: ConflictValue;
    current: ConflictValue;
    status: FieldStatus;
}

export type Values<K extends string> = Record<K, ConflictValue>;

/** Compare your edit and the stored record, each against the version you started from. */
export function compare<K extends string>(
    fields: ConflictField<K>[],
    base: Values<K>,
    mine: Values<K>,
    current: Values<K>,
): ConflictRow<K>[] {
    return fields.map((field) => {
        const mineChanged = !sameValue(mine[field.key], base[field.key]);
        const theirsChanged = !sameValue(current[field.key], base[field.key]);
        const agree = sameValue(mine[field.key], current[field.key]);
        const status: FieldStatus =
            mineChanged && theirsChanged && !agree
                ? 'both'
                : mineChanged && !agree
                  ? 'mine'
                  : theirsChanged
                    ? 'theirs'
                    : 'same';
        return {
            field,
            base: base[field.key],
            mine: mine[field.key],
            current: current[field.key],
            status,
        };
    });
}

/** Your changed fields laid on top of the current record; fields you did not touch take the current value. */
export function reapply<K extends string>(rows: ConflictRow<K>[]): Values<K> {
    const out = {} as Values<K>;
    for (const row of rows) {
        out[row.field.key] = changedByYou(row) ? row.mine : row.current;
    }
    return out;
}

export function changedByYou(row: Pick<ConflictRow, 'base' | 'mine'>): boolean {
    return !sameValue(row.mine, row.base);
}

export function changedByThem(row: Pick<ConflictRow, 'base' | 'current'>): boolean {
    return !sameValue(row.current, row.base);
}

export function show(row: Pick<ConflictRow, 'field'>, value: ConflictValue): string {
    if (row.field.format !== undefined) {
        return row.field.format(value);
    }
    if (Array.isArray(value)) {
        return value.length === 0 ? '–' : value.join(', ');
    }
    return value === null || value === '' ? '–' : String(value);
}

/** Rows where there is something to reconcile: anything but fields nobody changed. */
export function differing<K extends string>(rows: ConflictRow<K>[]): ConflictRow<K>[] {
    return rows.filter((row) => row.status !== 'same');
}
