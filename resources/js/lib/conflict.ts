/** Pure helpers behind ConflictDialog: which fields collided and what a reapply produces (ADR 0002 versions, 409 `Stale*`). */

export type ConflictValue = string | number | boolean | null;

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
        const mineChanged = mine[field.key] !== base[field.key];
        const theirsChanged = current[field.key] !== base[field.key];
        const status: FieldStatus =
            mineChanged && theirsChanged && mine[field.key] !== current[field.key]
                ? 'both'
                : mineChanged && mine[field.key] !== current[field.key]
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
        out[row.field.key] = row.mine !== row.base ? row.mine : row.current;
    }
    return out;
}

export function show(row: Pick<ConflictRow, 'field'>, value: ConflictValue): string {
    if (row.field.format !== undefined) {
        return row.field.format(value);
    }
    return value === null || value === '' ? '–' : String(value);
}

/** Rows where there is something to reconcile: anything but fields nobody changed. */
export function differing<K extends string>(rows: ConflictRow<K>[]): ConflictRow<K>[] {
    return rows.filter((row) => row.status !== 'same');
}
