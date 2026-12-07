import type { IconId } from '@/components/ui/icons';
import { incidentPath } from './codes';

/** Top bar links. Every entry links to a built page. */
export interface TopNavItem {
    id: string;
    label: string;
    href: string;
    adminOnly?: boolean;
    /** Other paths that belong to this area. */
    alsoPaths?: string[];
}

export const topNav: TopNavItem[] = [
    { id: 'incidents', label: 'Incidents', href: '/incidents' },
    { id: 'reference', label: 'Reference Data', href: '/reference-data' },
    {
        id: 'admin',
        label: 'System settings',
        href: '/settings',
        adminOnly: true,
        alsoPaths: ['/admin'],
    },
];

/** One entry of the Incident side navigation; `count` names a field of `App.Data.SectionCountsData`. */
export interface Section {
    id: string;
    label: string;
    icon: IconId;
    group: 'main' | 'resources' | 'manage';
    /** Path under `/incidents/{code}`; empty for the Overview. */
    path: string;
    /** Other paths that belong to this section. */
    alsoPaths?: string[];
    count?: keyof App.Data.SectionCountsData;
    accent?: boolean;
}

/** Add a section here; the layout never changes. Groups render in `sectionGroups` order. */
export const sections: Section[] = [
    { id: 'overview', label: 'Overview', icon: 'overview', group: 'main', path: '' },
    {
        id: 'timeline',
        label: 'Timeline',
        icon: 'timeline',
        group: 'main',
        path: 'timeline',
        count: 'events',
    },
    { id: 'report', label: 'Reports', icon: 'report', group: 'main', path: 'reports' },
    { id: 'graph', label: 'Graph', icon: 'graph', group: 'main', path: 'graph' },
    {
        id: 'review',
        label: 'Review',
        icon: 'review',
        group: 'resources',
        path: 'review',
        count: 'review',
        accent: true,
    },
    {
        id: 'observations',
        label: 'Observations',
        icon: 'observations',
        group: 'resources',
        path: 'observations',
        count: 'observations',
    },
    {
        id: 'evidence',
        label: 'Evidence',
        icon: 'evidence',
        group: 'resources',
        path: 'evidence',
        count: 'evidence',
    },
    {
        id: 'indicators',
        label: 'Indicators',
        icon: 'fingerprint',
        group: 'resources',
        path: 'indicators',
        count: 'indicators',
    },
    {
        id: 'findings',
        label: 'Findings',
        icon: 'findings',
        group: 'resources',
        path: 'findings',
        count: 'findings',
    },
    {
        id: 'actions',
        label: 'Actions',
        icon: 'shield',
        group: 'resources',
        path: 'actions',
        count: 'actions',
    },
    { id: 'imports', label: 'Imports', icon: 'import', group: 'manage', path: 'imports' },
    { id: 'exports', label: 'Exports', icon: 'export', group: 'manage', path: 'exports' },
    {
        id: 'settings',
        label: 'Settings',
        icon: 'settings',
        group: 'manage',
        path: 'status',
        alsoPaths: ['members', 'agents', 'tags'],
    },
];

export const sectionGroups: { id: Section['group']; label: string | null }[] = [
    { id: 'main', label: null },
    { id: 'resources', label: 'Resources' },
    { id: 'manage', label: 'Manage' },
];

export function sectionHref(code: string, section: Section): string {
    return incidentPath(code, section.path);
}

/** The Overview matches its path exactly; every other section also owns the pages below it. */
export function isCurrent(section: Section, code: string, url: string): boolean {
    const path = url.split('?')[0] ?? url;
    if (section.path === '') {
        return path === sectionHref(code, section);
    }
    return [section.path, ...(section.alsoPaths ?? [])].some((own) => {
        const href = incidentPath(code, own);
        return path === href || path.startsWith(`${href}/`);
    });
}

/** The tabs of the Incident settings page; each is its own page. */
export const settingsTabs = [
    { id: 'status', label: 'Status', path: 'status' },
    { id: 'members', label: 'Members', path: 'members' },
    { id: 'agents', label: 'Agents', path: 'agents' },
    { id: 'tags', label: 'Tags', path: 'tags' },
];
