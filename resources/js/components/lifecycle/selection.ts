type Section = App.Data.ReportEligibleSectionData;
type Preview = App.Data.ReportSelectionPreviewData;

export function unticked(sections: Section[]): string[] {
    return sections.flatMap((s) => s.items.filter((i) => !i.selected).map((i) => i.code));
}

export function setSection(
    sections: Section[],
    key: Section['section'],
    selected: boolean,
): Section[] {
    return sections.map((s) =>
        s.section === key ? { ...s, items: s.items.map((i) => ({ ...i, selected })) } : s,
    );
}

export function toggleItem(sections: Section[], code: string): Section[] {
    return sections.map((s) => ({
        ...s,
        items: s.items.map((i) => (i.code === code ? { ...i, selected: !i.selected } : i)),
    }));
}

/** "12 of 840 Events, Highlighted"; the mode is named only when it narrows. */
export function eventsHeading(
    preview: Pick<Preview, 'events_selected' | 'events_total' | 'events_mode'>,
): string {
    const mode = preview.events_mode === 'highlighted' ? ', Highlighted' : '';
    return `${preview.events_selected} of ${preview.events_total} Events${mode}`;
}

export function citedWarning(w: App.Data.ReportCitedExcludedData): string {
    return `${w.code} is excluded but cited by ${w.cited_by.join(', ')}; it stays in the footnotes.`;
}
