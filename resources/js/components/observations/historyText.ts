/** Wording for History changes: audit column names become labels and an empty before is "set to", not `"" to "x"`. */

const labels: Record<string, string> = {
    code: 'Code',
    kind: 'Kind',
    name: 'Name',
    os: 'Operating system',
    review_state: 'Review State',
    natural_key: 'Natural key',
    host_type: 'Host type',
    first_seen: 'First seen',
    last_seen: 'Last seen',
    product_version: 'Product version',
    software: 'Software',
};

export function fieldLabel(field: string): string {
    const known = labels[field];
    if (known !== undefined) {
        return known;
    }
    const spaced = field.replaceAll('_', ' ');
    return spaced.charAt(0).toUpperCase() + spaced.slice(1);
}

export interface Change {
    field: string;
    before: string;
    after: string;
}

/** One line for a creation (everything that was set), one line per field otherwise. */
export function changeLines(action: string, changes: readonly Change[]): string[] {
    if (action === 'created') {
        const set = changes
            .filter((c) => c.after !== '')
            .map((c) => `${fieldLabel(c.field)} ${c.after}`);
        return set.length === 0 ? [] : [`Created with ${set.join(', ')}`];
    }
    return changes.map((c) => {
        const label = fieldLabel(c.field);
        if (c.before === '') {
            return `${label} set to "${c.after}"`;
        }
        return c.after === ''
            ? `${label} cleared (was "${c.before}")`
            : `${label}: "${c.before}" to "${c.after}"`;
    });
}
