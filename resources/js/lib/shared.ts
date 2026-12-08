import { usePage } from '@inertiajs/vue3';
import { type ComputedRef, computed } from 'vue';

/** Props every Inertia response carries, as `HandleInertiaRequests::share` sends them. */
export interface SharedProps {
    auth: { user: App.Data.PrincipalData | null };
    /** Where the browser's Echo client connects; null when live updates are not configured. */
    reverb: App.Data.ReverbClientData | null;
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
