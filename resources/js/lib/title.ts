const MAX = 60;

function shorten(text: string): string {
    if (text.length <= MAX) {
        return text;
    }
    const cut = text.slice(0, MAX);
    const space = cut.lastIndexOf(' ');
    return `${(space > MAX / 2 ? cut.slice(0, space) : cut).trimEnd()}…`;
}

export function pageTitle(parts: {
    code?: string | undefined;
    title?: string | undefined;
    incident?: string | undefined;
}): string {
    const own = shorten([parts.code, parts.title].filter(Boolean).join(' '));
    return parts.incident && parts.incident !== parts.code ? `${own} - ${parts.incident}` : own;
}

export function appTitle(page: string): string {
    return page ? `${page} - Imladris` : 'Imladris';
}
