import type { IconId } from '@/components/ui/icons';
import { incidentPath } from './codes';

/** Top bar links. A ticket that builds its area sets `enabled: true`; nothing links to a page that does not exist yet. */
export interface TopNavItem {
    id: string;
    label: string;
    href: string;
    enabled: boolean;
    adminOnly?: boolean;
}

export const topNav: TopNavItem[] = [
    { id: 'incidents', label: 'Incidents', href: '/incidents', enabled: true },
    { id: 'review', label: 'Review queue', href: '/review', enabled: false },
    { id: 'reference', label: 'Reference Data', href: '/reference-data', enabled: false },
    { id: 'admin', label: 'Admin', href: '/settings', enabled: true, adminOnly: true },
];

/** One entry of the Incident side navigation; `count` names a field of `App.Data.SectionCountsData`. */
export interface Section {
    id: string;
    label: string;
    icon: IconId;
    group: 'main' | 'manage';
    /** Path under `/incidents/{code}`; empty for the Overview. */
    path: string;
    enabled: boolean;
    count?: keyof App.Data.SectionCountsData;
    accent?: boolean;
}

/** Add your section by flipping `enabled`; the layout never changes. Order and groups follow the mockups. */
export const sections: Section[] = [
    { id: 'overview', label: 'Overview', icon: 'overview', group: 'main', path: '', enabled: true },
    {
        id: 'observations',
        label: 'Observations',
        icon: 'observations',
        group: 'main',
        path: 'observations',
        enabled: false,
        count: 'observations',
    },
    {
        id: 'evidence',
        label: 'Evidence',
        icon: 'evidence',
        group: 'main',
        path: 'evidence',
        enabled: false,
        count: 'evidence',
    },
    {
        id: 'findings',
        label: 'Findings',
        icon: 'findings',
        group: 'main',
        path: 'findings',
        enabled: false,
        count: 'findings',
    },
    {
        id: 'timeline',
        label: 'Timeline',
        icon: 'timeline',
        group: 'main',
        path: 'timeline',
        enabled: false,
        count: 'events',
    },
    { id: 'graph', label: 'Graph', icon: 'graph', group: 'main', path: 'graph', enabled: false },
    {
        id: 'review',
        label: 'Review',
        icon: 'review',
        group: 'main',
        path: 'review',
        enabled: false,
        count: 'review',
        accent: true,
    },
    {
        id: 'imports',
        label: 'Imports',
        icon: 'import',
        group: 'manage',
        path: 'imports',
        enabled: false,
    },
    {
        id: 'exports',
        label: 'Exports',
        icon: 'export',
        group: 'manage',
        path: 'exports',
        enabled: true,
    },
    {
        id: 'markings',
        label: 'Markings',
        icon: 'tag',
        group: 'manage',
        path: 'markings',
        enabled: true,
    },
    {
        id: 'report',
        label: 'Report',
        icon: 'report',
        group: 'manage',
        path: 'reports',
        enabled: false,
    },
    {
        id: 'members',
        label: 'Members',
        icon: 'members',
        group: 'manage',
        path: 'members',
        enabled: true,
    },
    {
        id: 'status',
        label: 'Status',
        icon: 'status',
        group: 'manage',
        path: 'status',
        enabled: false,
    },
];

export function sectionHref(code: string, section: Section): string {
    return incidentPath(code, section.path);
}

/** The Overview matches its path exactly; every other section also owns the pages below it. */
export function isCurrent(section: Section, code: string, url: string): boolean {
    const path = url.split('?')[0] ?? url;
    const href = sectionHref(code, section);
    return section.path === '' ? path === href : path === href || path.startsWith(`${href}/`);
}
