const key = (list: string): string => `list-memory:${list}`;

type Memory = { url: string; scroll: number };

export function rememberList(list: string, url: string, scroll: number): void {
    sessionStorage.setItem(key(list), JSON.stringify({ url, scroll } satisfies Memory));
}

export function recallList(list: string): Memory | null {
    const raw = sessionStorage.getItem(key(list));
    if (raw === null) return null;
    try {
        const parsed: unknown = JSON.parse(raw);
        if (
            typeof parsed === 'object' &&
            parsed !== null &&
            'url' in parsed &&
            'scroll' in parsed &&
            typeof parsed.url === 'string' &&
            typeof parsed.scroll === 'number'
        ) {
            return { url: parsed.url, scroll: parsed.scroll };
        }
    } catch {
        // A damaged entry is the same as none.
    }
    return null;
}
