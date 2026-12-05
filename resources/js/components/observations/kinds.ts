import type { IconId } from '@/components/ui/icons';

type Kind = App.Observations.Kind;

export const kindLabel: Record<Kind, string> = {
    host: 'Host',
    ip_address: 'IP Address',
    domain_name: 'Domain Name',
    network: 'Network',
    service: 'Service',
    file: 'File',
    user_account: 'User Account',
    identity: 'Identity',
    threat_actor: 'Threat Actor',
    exposure: 'Exposure',
    software: 'Software',
};

export const kindPrefix: Record<Kind, string> = {
    host: 'HO',
    ip_address: 'IP',
    domain_name: 'DN',
    network: 'NW',
    service: 'SV',
    file: 'FI',
    user_account: 'UA',
    identity: 'ID',
    threat_actor: 'TA',
    exposure: 'EX',
    software: 'SW',
};

export const kindIcon: Record<Kind, IconId> = {
    host: 'host',
    ip_address: 'globe',
    domain_name: 'globe',
    network: 'link',
    service: 'radio',
    file: 'file',
    user_account: 'user',
    identity: 'user',
    threat_actor: 'alert-octagon',
    exposure: 'shield',
    software: 'archive',
};

export const kinds = Object.keys(kindLabel) as Kind[];

/** A form control for one attribute; `ref` offers Observations of those Kinds by code. */
export interface FieldSpec {
    name: string;
    label: string;
    hint?: string;
    required?: boolean;
    type?: 'text' | 'number' | 'select' | 'ref' | 'instant' | 'textarea' | 'tags' | 'list';
    options?: readonly string[];
    ref?: readonly Kind[];
    full?: boolean;
    /** Kept behind a disclosure on the form; the fields that identify the record stay in view. */
    more?: boolean;
}

const THREAT_ACTOR_TYPES = [
    'activist',
    'competitor',
    'crime-syndicate',
    'criminal',
    'hacker',
    'insider-accidental',
    'insider-disgruntled',
    'nation-state',
    'sensationalist',
    'spy',
    'terrorist',
    'unknown',
] as const;

/** Mirrors each Kind's rules in `app/Observations/Kinds`; the server stays the judge and its errors are shown per field. */
export const kindFields: Record<Kind, FieldSpec[]> = {
    host: [
        { name: 'name', label: 'Name', required: true, full: true },
        {
            name: 'host_type',
            label: 'Host type',
            type: 'select',
            options: ['physical', 'virtual', 'container', 'cloud'],
        },
        { name: 'os', label: 'Operating system' },
        {
            name: 'first_seen',
            label: 'First seen',
            type: 'instant',
            hint: 'UTC, for example 2026-11-28T02:31:00Z',
        },
        {
            name: 'last_seen',
            label: 'Last seen',
            type: 'instant',
            hint: 'UTC, for example 2026-11-29T18:40:00Z',
        },
    ],
    ip_address: [{ name: 'address', label: 'Address', required: true, hint: 'IPv4 or IPv6' }],
    domain_name: [{ name: 'name', label: 'Domain name', required: true, full: true }],
    network: [{ name: 'cidr', label: 'CIDR', required: true, hint: 'For example 10.20.0.0/16' }],
    service: [
        {
            name: 'protocol',
            label: 'Protocol',
            type: 'select',
            options: ['tcp', 'udp'],
            required: true,
        },
        { name: 'port', label: 'Port', type: 'number', required: true },
        { name: 'product', label: 'Product' },
        { name: 'product_version', label: 'Product version' },
        {
            name: 'host',
            label: 'Host',
            type: 'ref',
            ref: ['host'],
            hint: 'The Host the Service runs on',
        },
        {
            name: 'software',
            label: 'Software',
            type: 'ref',
            ref: ['software'],
            more: true,
            hint: 'The product behind the Service, when identified',
        },
    ],
    file: [
        { name: 'name', label: 'Name', full: true },
        { name: 'path', label: 'Path' },
        { name: 'sha256', label: 'SHA-256', hint: 'A file needs a hash, or a name and a Host' },
        { name: 'sha1', label: 'SHA-1' },
        { name: 'md5', label: 'MD5' },
        { name: 'size_bytes', label: 'Size in bytes', type: 'number' },
        { name: 'host', label: 'Host', type: 'ref', ref: ['host'] },
    ],
    user_account: [
        {
            name: 'account_type',
            label: 'Account type',
            required: true,
            hint: 'For example windows-domain',
        },
        { name: 'login', label: 'Login', required: true },
    ],
    identity: [
        { name: 'name', label: 'Name', required: true, full: true },
        {
            name: 'identity_class',
            label: 'Class',
            type: 'select',
            options: ['individual', 'group', 'system', 'organization', 'class', 'unspecified'],
        },
    ],
    threat_actor: [
        { name: 'name', label: 'Name', required: true, full: true },
        {
            name: 'threat_actor_types',
            label: 'Types',
            type: 'tags',
            options: THREAT_ACTOR_TYPES,
            full: true,
        },
    ],
    exposure: [
        {
            name: 'target',
            label: 'Affected Host, Service or Software',
            type: 'ref',
            ref: ['host', 'service', 'software'],
            required: true,
            hint: 'Pick a Host, Service or Software. Software reaches every Host it is installed on.',
        },
        {
            name: 'vulnerability',
            label: 'Vulnerability',
            hint: 'A CVE id, for example CVE-2020-0796',
        },
        {
            name: 'weakness',
            label: 'Described weakness',
            type: 'textarea',
            full: true,
            hint: 'Only when Reference Data has no match.',
        },
        {
            name: 'status',
            label: 'Status',
            type: 'select',
            options: ['suspected', 'confirmed', 'exploited', 'remediated'],
        },
    ],
    software: [
        { name: 'name', label: 'Name', required: true, full: true },
        { name: 'vendor', label: 'Vendor' },
        { name: 'product_version', label: 'Version' },
        {
            name: 'cpe',
            label: 'CPE',
            full: true,
            more: true,
            hint: 'CPE 2.3 string; identifies the product when given.',
        },
        { name: 'swid', label: 'SWID tag', full: true, more: true },
        {
            name: 'languages',
            label: 'Languages',
            type: 'list',
            more: true,
            hint: 'Separated by commas',
        },
    ],
};

export type ConfidenceLabel = 'none' | 'low' | 'med' | 'high';
export const confidenceLabels: ConfidenceLabel[] = ['none', 'low', 'med', 'high'];
/** The STIX scale bands (None 0, Low 1-29, Med 30-69, High 70-100); the form sends one representative score. */
export const confidenceScore: Record<ConfidenceLabel, number> = {
    none: 0,
    low: 15,
    med: 50,
    high: 85,
};

export function describe(observation: {
    kind: Kind;
    attributes: Record<string, string | number | null>;
}): string {
    const a = observation.attributes;
    const text = (key: string): string => {
        const value = a[key];
        return value === null || value === undefined ? '' : String(value);
    };
    switch (observation.kind) {
        case 'host':
            return [text('os'), text('host_type')].filter(Boolean).join(', ');
        case 'service':
            return text('host') === '' ? '' : `on ${text('host')}`;
        case 'file':
            return text('sha256') === ''
                ? text('host')
                : `sha256 ${text('sha256').slice(0, 6)}…${text('sha256').slice(-4)}`;
        case 'user_account':
            return text('account_type');
        case 'exposure':
            return text('status');
        case 'software':
            return text('vendor');
        default:
            return '';
    }
}

/** Form values for one Kind from its attributes; arrays only where the field is a tag list. */
export function valuesFrom(
    kind: Kind,
    attributes: Record<string, string | number | null | string[]>,
): Record<string, string | string[]> {
    const values: Record<string, string | string[]> = {};
    for (const field of kindFields[kind]) {
        const value = attributes[field.name];
        values[field.name] =
            field.type === 'tags'
                ? Array.isArray(value)
                    ? value
                    : []
                : field.type === 'list' && Array.isArray(value)
                  ? value.join(', ')
                  : value === null || value === undefined || Array.isArray(value)
                    ? ''
                    : String(value);
    }
    return values;
}

/** The request body: empty strings become null (the server treats them as unset), numbers stay numbers. */
/** The attribute fields of `POST|PATCH /observations`, which Scramble documents from a FormRequest (no generated Data). */
export type AttributePayload = Record<string, string | number | string[] | null>;

export function payloadFrom(
    kind: Kind,
    values: Record<string, string | string[]>,
): AttributePayload {
    const body: AttributePayload = {};
    for (const field of kindFields[kind]) {
        const value = values[field.name];
        if (value === undefined) {
            continue;
        }
        if (Array.isArray(value)) {
            body[field.name] = value;
        } else if (field.type === 'list') {
            body[field.name] = value
                .split(',')
                .map((item) => item.trim())
                .filter(Boolean);
        } else if (value === '') {
            body[field.name] = null;
        } else {
            body[field.name] = field.type === 'number' ? Number(value) : value;
        }
    }
    return body;
}
