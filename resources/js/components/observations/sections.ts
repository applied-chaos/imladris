export interface Section {
    label: string;
    /** Row count, or null while still loading. */
    rows: number | null;
}

/** One line naming the empty sections of an Observation view, so they take no space of their own. */
export function noneYet(sections: Section[]): string | null {
    const empty = sections.filter((s) => s.rows === 0).map((s) => s.label);
    return empty.length === 0 ? null : `None yet: ${empty.join(', ')}.`;
}
