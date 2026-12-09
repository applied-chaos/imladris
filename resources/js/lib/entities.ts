import { formatUtc } from '@/lib/format';

type Identifier = App.Data.EntityIdentifierData;
type Kind = App.Entities.EntityKind;
type Namespace = App.Entities.IdentifierNamespace;

export const kindLabels: Record<Kind, string> = {
    server: 'Server',
    application: 'Application',
    account: 'Account',
    ip: 'IP address',
    domain: 'Domain',
    process: 'Process',
    file: 'File',
    dataset: 'Dataset',
    actor: 'Actor',
};

export const kinds = Object.keys(kindLabels) as Kind[];

export const namespaceLabels: Record<Namespace, string> = {
    hostname: 'Hostname',
    fqdn: 'FQDN',
    ip: 'IP address',
    mac: 'MAC address',
    aws_instance_id: 'AWS instance ID',
    username: 'Username',
    email: 'Email',
};

export type IdentifierState = 'active' | 'ended' | 'future';

/** Windows are half-open `[valid_from, valid_to)`; a missing bound is unbounded. */
export function identifierState(identifier: Identifier, now: Date = new Date()): IdentifierState {
    if (identifier.valid_from !== null && new Date(identifier.valid_from) > now) {
        return 'future';
    }
    if (identifier.valid_to !== null && new Date(identifier.valid_to) <= now) {
        return 'ended';
    }
    return 'active';
}

export function windowText(identifier: Identifier): string {
    const from = identifier.valid_from === null ? null : formatUtc(identifier.valid_from);
    const to = identifier.valid_to === null ? null : formatUtc(identifier.valid_to);
    if (from === null && to === null) {
        return 'Always';
    }
    if (from === null) {
        return `Until ${to}`;
    }
    return to === null ? `From ${from}` : `${from} to ${to}`;
}

const keyOf = (identifier: Identifier): string =>
    [
        identifier.namespace,
        identifier.value,
        identifier.valid_from ?? '',
        identifier.valid_to ?? '',
    ].join('|');

export interface IdentifierChanges {
    added: Identifier[];
    removed: Identifier[];
}

/** What a Revision changed in the identifier list; a window that moved shows as one removed and one added. */
export function identifierChanges(previous: Identifier[], next: Identifier[]): IdentifierChanges {
    const before = new Set(previous.map(keyOf));
    const after = new Set(next.map(keyOf));
    return {
        added: next.filter((identifier) => !before.has(keyOf(identifier))),
        removed: previous.filter((identifier) => !after.has(keyOf(identifier))),
    };
}

/** Current identifiers in reading order: by namespace, then value, then start of window. */
export function sortedIdentifiers(identifiers: Identifier[]): Identifier[] {
    return [...identifiers].sort(
        (a, b) =>
            a.namespace.localeCompare(b.namespace) ||
            a.value.localeCompare(b.value) ||
            (a.valid_from ?? '').localeCompare(b.valid_from ?? ''),
    );
}
