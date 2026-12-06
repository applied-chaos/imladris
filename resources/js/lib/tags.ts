/** Keep in step with App\Tags\TagColour and resources/css/app.css */
export const TAG_COLOURS = [
    'red',
    'orange',
    'amber',
    'green',
    'teal',
    'blue',
    'purple',
    'pink',
] as const satisfies readonly App.Tags.TagColour[];

export const TAG_NAME_MAX = 50;

const NAME = /^[a-z0-9-]+$/;

/** Why `name` cannot be a Tag, or null when it can (the server holds the same rule). */
export function tagNameError(name: string): string | null {
    if (name === '') {
        return 'Enter a Tag name.';
    }
    if (name.length > TAG_NAME_MAX) {
        return `A Tag name is at most ${TAG_NAME_MAX} characters.`;
    }
    return NAME.test(name) ? null : 'Use only a-z, 0-9 and hyphens.';
}

export function tagClass(color: App.Tags.TagColour | null): string {
    return color === null ? '' : `tag-${color}`;
}

export function highlightColour(tags: readonly App.Data.TagData[]): App.Tags.TagColour | null {
    return tags.find((tag) => tag.color !== null)?.color ?? null;
}

export function highlightClass(tags: readonly App.Data.TagData[]): string {
    const colour = highlightColour(tags);
    return colour === null ? '' : `has-highlight ${tagClass(colour)}`;
}
