import type { IconId } from '@/components/ui/icons';

/** Top bar links. Every entry links to a built page. */
export interface TopNavItem {
    id: string;
    label: string;
    href: string;
    adminOnly?: boolean;
    /** Shown only to someone holding it on at least one Incident; the page refuses everyone else. */
    capability?: App.Incidents.Capability;
    /** Other paths that belong to this area. */
    alsoPaths?: string[];
}

export const topNav: TopNavItem[] = [
    { id: 'home', label: 'Home', href: '/' },
    { id: 'incidents', label: 'Incidents', href: '/incidents' },
    { id: 'entities', label: 'Entities', href: '/entities', capability: 'entity.read' },
    { id: 'estate', label: 'Estate', href: '/estate', capability: 'entity.read' },
    {
        id: 'vulnerabilities',
        label: 'Vulnerabilities',
        href: '/vulnerabilities',
        capability: 'vulnerability.read',
    },
    { id: 'search', label: 'Search', href: '/search', capability: 'incident.view' },
    { id: 'admin', label: 'System settings', href: '/settings', adminOnly: true },
];

/** One entry of the Incident side navigation. */
export interface Section {
    id: string;
    label: string;
    icon: IconId;
    /** Path under `/incidents/{incident}`; empty for the Overview. */
    path: string;
    /** What the section's page requires on the Incident; without it the link is hidden. */
    capability: App.Incidents.Capability;
    count?: keyof App.Data.SectionCountsData;
    /** Highlight the count when it is above zero (work waiting). */
    accent?: boolean;
}

export const sections: Section[] = [
    { id: 'overview', label: 'Overview', icon: 'overview', path: '', capability: 'incident.view' },
    {
        id: 'timeline',
        label: 'Timeline',
        icon: 'timeline',
        path: 'timeline',
        capability: 'timeline.read',
    },
    {
        id: 'evidence',
        label: 'Evidence',
        icon: 'evidence',
        path: 'evidence',
        capability: 'evidence.read_derived',
        count: 'evidence',
    },
    {
        id: 'assertions',
        label: 'Assertions',
        icon: 'assertions',
        path: 'assertions',
        capability: 'assertion.read',
        count: 'assertions',
    },
    {
        id: 'review',
        label: 'Review queue',
        icon: 'review',
        path: 'review',
        capability: 'assertion.read',
        count: 'review',
        accent: true,
    },
    {
        id: 'investigations',
        label: 'Investigations',
        icon: 'search',
        path: 'investigations',
        capability: 'investigation.read',
        count: 'investigations',
    },
    {
        id: 'reports',
        label: 'Reports',
        icon: 'report',
        path: 'reports',
        capability: 'report.read',
        count: 'reports',
    },
];

export function sectionHref(incident: string, section: Section): string {
    return section.path === ''
        ? `/incidents/${incident}`
        : `/incidents/${incident}/${section.path}`;
}

/** Compares the segment after the Incident only, so a URL naming the Incident by UUID or reference matches alike. */
export function isCurrent(section: Section, url: string): boolean {
    const [area, incident, sub = ''] = (url.split('?')[0] ?? '')
        .split('/')
        .filter((part) => part !== '');
    return area === 'incidents' && incident !== undefined && sub === section.path;
}

/** Links between the System settings pages; the page itself says which is current. */
export const settingsTabs: { id: string; label: string; href: string }[] = [
    { id: 'allowlist', label: 'Sign-in allowlist', href: '/settings/allowlist' },
    { id: 'agents', label: 'Agents', href: '/settings/agents' },
    { id: 'purges', label: 'Purge', href: '/settings/purges' },
];
