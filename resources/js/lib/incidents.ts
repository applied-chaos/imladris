type Incident = App.Data.IncidentData;
type Role = App.Incidents.Role;

export const roleLabels: Record<Role, string> = {
    investigator: 'Investigator',
    reviewer: 'Reviewer',
    blue_team_operator: 'Blue-team operator',
    agent: 'Agent',
    read_only_stakeholder: 'Read-only stakeholder',
};

export const roles = Object.keys(roleLabels) as Role[];

export interface TreeRow {
    incident: Incident;
    depth: number;
}

/**
 * The Incidents in tree order (parents before children, siblings by reference). One whose parent the caller cannot
 * see is a root, so a Role on a sub-incident still shows it.
 */
export function flattenTree(incidents: Incident[]): TreeRow[] {
    const known = new Set(incidents.map((incident) => incident.id));
    const children = new Map<string | null, Incident[]>();
    for (const incident of incidents) {
        const key =
            incident.parent_id !== null && known.has(incident.parent_id)
                ? incident.parent_id
                : null;
        children.set(key, [...(children.get(key) ?? []), incident]);
    }

    const rows: TreeRow[] = [];
    const walk = (parent: string | null, depth: number): void => {
        for (const incident of children.get(parent) ?? []) {
            rows.push({ incident, depth });
            walk(incident.id, depth + 1);
        }
    };
    walk(null, 0);
    return rows;
}

/** The Roles the caller may grant: Reviewer is for Administrators only (ADR 0043). */
export function grantableRoles(isAdministrator: boolean): Role[] {
    return roles.filter((role) => role !== 'reviewer' || isAdministrator);
}
