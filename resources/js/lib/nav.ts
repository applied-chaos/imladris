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
    { id: 'home', label: 'Home', href: '/' },
    { id: 'incidents', label: 'Incidents', href: '/incidents' },
    { id: 'entities', label: 'Entities', href: '/entities' },
    { id: 'estate', label: 'Estate', href: '/estate' },
    { id: 'vulnerabilities', label: 'Vulnerabilities', href: '/vulnerabilities' },
    { id: 'search', label: 'Search', href: '/search' },
    { id: 'admin', label: 'System settings', href: '/settings', adminOnly: true },
];

/** Links between the System settings pages; the page itself says which is current. */
export const settingsTabs: { id: string; label: string; href: string }[] = [
    { id: 'allowlist', label: 'Sign-in allowlist', href: '/settings/allowlist' },
    { id: 'agents', label: 'Agents', href: '/settings/agents' },
    { id: 'purges', label: 'Purge', href: '/settings/purges' },
];
