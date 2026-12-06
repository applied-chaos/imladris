import type { IconId } from '@/components/ui/icons';
import { incidentPath } from './codes';

/** Top bar links. Every entry links to a built page. */
export interface TopNavItem {
    id: string;
    label: string;
    href: string;
    adminOnly?: boolean;
}

export const topNav: TopNavItem[] = [
    { id: 'incidents', label: 'Incidents', href: '/incidents' },
    { id: 'reference', label: 'Reference Data', href: '/reference-data' },
    { id: 'admin', label: 'Admin', href: '/settings', adminOnly: true },
];

/** One entry of the Incident side navigation; `count` names a field of `App.Data.SectionCountsData`. */
export interface Section {
    id: string;
    label: string;
    icon: IconId;
    group: 'main' | 'manage';
    /** Path under `/incidents/{code}`; empty for the Overview. */
    path: string;
    count?: keyof App.Data.SectionCountsData;
    accent?: boolean;
}

/** Add a section here; the layout never changes. Order and groups follow the mockups. */
export const sections: Section[] = [
    { id: 'overview', label: 'Overview', icon: 'overview', group: 'main', path: '' },
    {
        id: 'observations',
        label: 'Observations',
        icon: 'observations',
        group: 'main',
        path: 'observations',
        count: 'observations',
    },
    {
        id: 'evidence',
        label: 'Evidence',
        icon: 'evidence',
        group: 'main',
        path: 'evidence',
        count: 'evidence',
    },
    {
        id: 'findings',
        label: 'Findings',
        icon: 'findings',
        group: 'main',
        path: 'findings',
        count: 'findings',
    },
    {
        id: 'timeline',
        label: 'Timeline',
        icon: 'timeline',
        group: 'main',
        path: 'timeline',
        count: 'events',
    },
    { id: 'actions', label: 'Actions', icon: 'shield', group: 'main', path: 'actions' },
    {
        id: 'indicators',
        label: 'Indicators',
        icon: 'fingerprint',
        group: 'main',
        path: 'indicators',
    },
    { id: 'records', label: 'Records', icon: 'observations', group: 'main', path: 'records' },
    { id: 'graph', label: 'Graph', icon: 'graph', group: 'main', path: 'graph' },
    {
        id: 'review',
        label: 'Review',
        icon: 'review',
        group: 'main',
        path: 'review',
        count: 'review',
        accent: true,
    },
    {
        id: 'imports',
        label: 'Imports',
        icon: 'import',
        group: 'manage',
        path: 'imports',
    },
    {
        id: 'exports',
        label: 'Exports',
        icon: 'export',
        group: 'manage',
        path: 'exports',
    },
    {
        id: 'markings',
        label: 'Markings',
        icon: 'tag',
        group: 'manage',
        path: 'markings',
    },
    {
        id: 'tags',
        label: 'Tags',
        icon: 'tag',
        group: 'manage',
        path: 'tags',
    },
    {
        id: 'report',
        label: 'Report',
        icon: 'report',
        group: 'manage',
        path: 'reports',
    },
    {
        id: 'members',
        label: 'Members',
        icon: 'members',
        group: 'manage',
        path: 'members',
    },
    {
        id: 'status',
        label: 'Status',
        icon: 'status',
        group: 'manage',
        path: 'status',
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
