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

export function eventsHeading(
    preview: Pick<Preview, 'events_total'>,
    mode: Preview['events_mode'],
    selected: number,
): string {
    return `${selected} of ${preview.events_total} Events${mode === 'highlighted' ? ', Highlighted' : ''}`;
}

export function citedWarning(w: App.Data.ReportCitedExcludedData): string {
    return `${w.code} is excluded but cited by ${w.cited_by.join(', ')}; it stays in the footnotes.`;
}

export function findingOrder(sections: Section[]): string[] {
    return (sections.find((x) => x.section === 'findings')?.items ?? []).map((i) => i.code);
}

export function moveFinding(sections: Section[], code: string, by: -1 | 1): Section[] {
    return sections.map((s) => {
        const from = s.section === 'findings' ? s.items.findIndex((i) => i.code === code) : -1;
        const to = from + by;
        if (from < 0 || to < 0 || to >= s.items.length) {
            return s;
        }
        const items = s.items.map((item, index) =>
            index === from ? s.items[to] : index === to ? s.items[from] : item,
        );
        return {
            ...s,
            items: items.filter((item): item is NonNullable<typeof item> => item !== undefined),
        };
    });
}

export function applyQuick(
    sections: Section[],
    key: Section['section'],
    quick: App.Data.ReportQuickSelectData,
): Section[] {
    const codes = new Set(quick.codes);
    return sections.map((s) =>
        s.section === key
            ? { ...s, items: s.items.map((i) => ({ ...i, selected: codes.has(i.code) })) }
            : s,
    );
}
