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
    { id: 'admin', label: 'System settings', href: '/settings', adminOnly: true },
];
