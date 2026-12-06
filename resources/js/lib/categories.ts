import { kindLabel, kinds } from '@/components/observations/kinds';

type Category = App.Data.CategoryData;

export interface CategoryGroup {
    key: string;
    subject: App.Categories.CategorySubject;
    kind: string | null;
    title: string;
    items: Category[];
}

export interface CategoryOption {
    name: string;
    retired: boolean;
}

function titleOf(kind: string | null): string {
    if (kind === null) {
        return 'Events';
    }
    return kindLabel[kind as App.Observations.Kind] ?? kind;
}

/** Event list first, then each Observation kind in the form's kind order; only lists that have entries. */
export function groupCategories(list: readonly Category[]): CategoryGroup[] {
    const groups = new Map<string, CategoryGroup>();
    for (const item of list) {
        const key = item.kind === null ? 'event' : `observation:${item.kind}`;
        const group = groups.get(key) ?? {
            key,
            subject: item.subject,
            kind: item.kind,
            title: titleOf(item.kind),
            items: [],
        };
        group.items.push(item);
        groups.set(key, group);
    }
    const rank = (group: CategoryGroup): number =>
        group.kind === null ? -1 : kinds.indexOf(group.kind as App.Observations.Kind);
    return [...groups.values()].sort((a, b) => rank(a) - rank(b) || a.title.localeCompare(b.title));
}

/** Active names, plus the record's current one when retired so it is shown and kept. */
export function pickerOptions(
    active: readonly Category[],
    current: string | null,
): CategoryOption[] {
    const options = active.filter((c) => !c.retired).map((c) => ({ name: c.name, retired: false }));
    if (current !== null && current !== '' && !options.some((o) => o.name === current)) {
        options.unshift({ name: current, retired: true });
    }
    return options;
}

export function categoryUrl(subject: App.Categories.CategorySubject, kind: string | null): string {
    const params = new URLSearchParams({ subject });
    if (kind !== null) {
        params.set('kind', kind);
    }
    return `/api/categories?${params.toString()}`;
}
