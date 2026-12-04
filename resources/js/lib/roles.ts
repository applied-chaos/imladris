export type Role = App.Incidents.Role;

export const roleLabel: Record<Role, string> = {
    lead: 'Lead',
    analyst: 'Analyst',
    viewer: 'Viewer',
};

/** Strongest first, as the member table lists them. */
export const roles = ['lead', 'analyst', 'viewer'] as const satisfies readonly Role[];
/** The order the Add member form offers them. */
export const addRoles = ['analyst', 'viewer', 'lead'] as const satisfies readonly Role[];

export function parseRole(value: string): Role | undefined {
    return roles.find((role) => role === value);
}
