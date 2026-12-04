import { usePage } from '@inertiajs/vue3';
import { type ComputedRef, computed } from 'vue';

/** Props every Inertia response carries, as `HandleInertiaRequests::share` sends them. */
export interface SharedProps {
    auth: { user: App.Data.PrincipalData | null };
    incident: App.Data.IncidentContextData | null;
    /** Where the browser's Echo client connects; null when live updates are not configured. */
    reverb: App.Data.ReverbClientData | null;
    /** Proposed claims the caller may review, summed over their Incidents. */
    review_total: number;
    [key: string]: unknown;
}

export function useShared() {
    return usePage<SharedProps>();
}

/** The signed-in person. Pages behind auth always have one. */
export function useAuth(): ComputedRef<App.Data.PrincipalData> {
    const page = useShared();
    return computed(() => {
        const user = page.props.auth.user;
        if (user === null) {
            throw new Error('No signed-in principal on an authenticated page');
        }
        return user;
    });
}

/** The Incident context of `/incidents/{code}` pages. */
export function useIncidentContext(): ComputedRef<App.Data.IncidentContextData> {
    const page = useShared();
    return computed(() => {
        const context = page.props.incident;
        if (context === null) {
            throw new Error('No Incident context on an Incident page');
        }
        return context;
    });
}

export function useIncident(): ComputedRef<App.Data.IncidentData> {
    const context = useIncidentContext();
    return computed(() => context.value.incident);
}

/** Analyst or above on an open Incident: the server answers 423 to every write once it is closed. */
export function mayWrite(incident: Pick<App.Data.IncidentData, 'your_role' | 'status'>): boolean {
    return incident.your_role !== 'viewer' && incident.status !== 'closed';
}
