import { ref } from 'vue';

export type Theme = 'light' | 'dark';

const KEY = 'imladris-theme';

function isTheme(value: string | null | undefined): value is Theme {
    return value === 'light' || value === 'dark';
}

/** `?theme=` wins (handy for screenshots), then the saved choice; otherwise the stylesheet default (light). */
export function resolveTheme(search: string, saved: string | null): Theme {
    const asked = new URLSearchParams(search).get('theme');
    return isTheme(asked) ? asked : isTheme(saved) ? saved : 'light';
}

export const theme = ref<Theme>('light');

export function applyTheme(next: Theme, persist = false): void {
    theme.value = next;
    document.documentElement.dataset.theme = next;
    if (persist) {
        localStorage.setItem(KEY, next);
    }
}

export function initTheme(): void {
    applyTheme(resolveTheme(location.search, localStorage.getItem(KEY)));
}

export function toggleTheme(): void {
    applyTheme(theme.value === 'dark' ? 'light' : 'dark', true);
}
