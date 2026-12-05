import { api } from './api';

/** POST /logout with the CSRF header, then a full page load: the login page is not an Inertia page. */
export async function signOut(
    go: (url: string) => void = (url) => window.location.assign(url),
): Promise<void> {
    try {
        await api.post('/logout');
    } finally {
        go('/login');
    }
}
