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

const NAME = /^[a-z0-9:-]+$/;

export function tagNameError(name: string): string | null {
    if (name === '') {
        return 'Enter a Tag name.';
    }
    if (name.length > TAG_NAME_MAX) {
        return `A Tag name is at most ${TAG_NAME_MAX} characters.`;
    }
    return NAME.test(name) ? null : 'Use only a-z, 0-9, hyphens and colons.';
}

export function tagClass(color: App.Tags.TagColour | null): string {
    return color === null ? '' : `tag-${color}`;
}

export function colouredTags(tags: readonly App.Data.TagData[]): App.Data.TagData[] {
    return tags.filter((tag) => tag.color !== null);
}

export function highlightColour(tags: readonly App.Data.TagData[]): App.Tags.TagColour | null {
    return tags.find((tag) => tag.color !== null)?.color ?? null;
}

/** Class for the left colour stripe of a row; the colour is the server's `highlight`. */
export function stripeClass(colour: App.Tags.TagColour | null): string {
    return colour === null ? '' : `has-highlight ${tagClass(colour)}`;
}

export function highlightClass(tags: readonly App.Data.TagData[]): string {
    return stripeClass(highlightColour(tags));
}

export interface TagForm {
    name: string;
    color: App.Tags.TagColour | null;
    exportable: boolean;
}

/** Only the fields that differ from the stored Tag, so a save never rewrites what the user did not touch. */
export function tagChanges(
    tag: App.Data.ManagedTagData,
    form: TagForm,
    withExportable: boolean,
): Record<string, unknown> {
    const changes: Record<string, unknown> = {};
    if (form.name !== tag.name) {
        changes.name = form.name;
    }
    if (form.color !== tag.color) {
        changes.color = form.color;
    }
    if (withExportable && form.exportable !== tag.exportable) {
        changes.exportable = form.exportable;
    }
    return changes;
}
