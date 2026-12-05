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
    mutex: 'Mutex',
    x509_certificate: 'X.509 Certificate',
    registry_key: 'Registry Key',
    url: 'URL',
    network_traffic: 'Network Traffic',
    email_address: 'Email Address',
    email_message: 'Email Message',
    autonomous_system: 'Autonomous System',
    process: 'Process',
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
    mutex: 'MX',
    x509_certificate: 'XC',
    registry_key: 'RK',
    url: 'UR',
    network_traffic: 'NT',
    email_address: 'EA',
    email_message: 'EM',
    autonomous_system: 'AS',
    process: 'PR',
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
    mutex: 'lock',
    x509_certificate: 'shield',
    registry_key: 'file',
    url: 'link',
    network_traffic: 'globe',
    email_address: 'tag',
    email_message: 'file',
    autonomous_system: 'globe',
    process: 'file',
};

export const kinds = Object.keys(kindLabel) as Kind[];

export type AttributeValue = string | number | boolean | string[] | null;

export interface FieldSpec {
    name: string;
    label: string;
    hint?: string;
    required?: boolean;
    type?:
        | 'text'
        | 'number'
        | 'select'
        | 'ref'
        | 'instant'
        | 'textarea'
        | 'tags'
        | 'refs'
        | 'bool'
        | 'lines';
    options?: readonly string[];
    ref?: readonly Kind[];
    full?: boolean;
    advanced?: boolean;
}

const REGISTRY_DATA_TYPES = [
    'REG_NONE',
    'REG_SZ',
    'REG_EXPAND_SZ',
    'REG_BINARY',
    'REG_DWORD',
    'REG_DWORD_BIG_ENDIAN',
    'REG_LINK',
    'REG_MULTI_SZ',
    'REG_RESOURCE_LIST',
    'REG_FULL_RESOURCE_DESCRIPTION',
    'REG_RESOURCE_REQUIREMENTS_LIST',
    'REG_QWORD',
] as const;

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

const INFRASTRUCTURE_TYPES = [
    'amplification',
    'anonymization',
    'botnet',
    'command-and-control',
    'control',
    'exfiltration',
    'hosting-malware',
    'hosting-target-lists',
    'phishing',
    'reconnaissance',
    'staging',
    'undefined',
] as const;

const infrastructureTypes: FieldSpec = {
    name: 'infrastructure_types',
    label: 'Infrastructure types',
    type: 'tags',
    options: INFRASTRUCTURE_TYPES,
    full: true,
    advanced: true,
};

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
            hint: 'With an offset, for example 2026-11-28T02:31:00Z',
            advanced: true,
        },
        {
            name: 'last_seen',
            label: 'Last seen',
            type: 'instant',
            hint: 'With an offset, for example 2026-11-29T18:40:00Z',
            advanced: true,
        },
        {
            name: 'mac_addresses',
            label: 'MAC addresses',
            type: 'lines',
            hint: 'One per line, for example 00:1a:2b:3c:4d:5e',
            full: true,
            advanced: true,
        },
        infrastructureTypes,
    ],
    ip_address: [
        { name: 'address', label: 'Address', required: true, hint: 'IPv4 or IPv6' },
        infrastructureTypes,
    ],
    domain_name: [
        { name: 'name', label: 'Domain name', required: true, full: true },
        infrastructureTypes,
    ],
    autonomous_system: [
        {
            name: 'number',
            label: 'AS number',
            type: 'number',
            required: true,
            hint: '0 to 4294967295',
        },
        { name: 'name', label: 'Name', advanced: true },
        { name: 'rir', label: 'Registry', hint: 'For example RIPE NCC', advanced: true },
    ],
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
            advanced: true,
            hint: 'The product behind the Service, when identified',
        },
    ],
    file: [
        { name: 'name', label: 'Name', full: true },
        { name: 'path', label: 'Path' },
        { name: 'sha256', label: 'SHA-256', hint: 'A file needs a hash, or a name and a Host' },
        {
            name: 'host',
            label: 'Host',
            type: 'ref',
            ref: ['host'],
            hint: 'Needed to record created, modified or accessed times',
        },
        { name: 'sha1', label: 'SHA-1', advanced: true },
        { name: 'md5', label: 'MD5', advanced: true },
        { name: 'size_bytes', label: 'Size in bytes', type: 'number', advanced: true },
        { name: 'mime_type', label: 'MIME type', advanced: true },
        { name: 'imphash', label: 'Import hash', hint: 'MD5 of the import table', advanced: true },
        { name: 'signer', label: 'Signer', advanced: true },
        {
            name: 'compile_time',
            label: 'Compile time',
            type: 'instant',
            hint: 'With an offset',
            advanced: true,
        },
        {
            name: 'ctime',
            label: 'Created',
            type: 'instant',
            hint: 'With an offset; needs a Host',
            advanced: true,
        },
        {
            name: 'mtime',
            label: 'Modified',
            type: 'instant',
            hint: 'With an offset; needs a Host',
            advanced: true,
        },
        {
            name: 'atime',
            label: 'Accessed',
            type: 'instant',
            hint: 'With an offset; needs a Host',
            advanced: true,
        },
    ],
    user_account: [
        {
            name: 'account_type',
            label: 'Account type',
            required: true,
            hint: 'For example windows-domain',
        },
        { name: 'login', label: 'Login', required: true },
        { name: 'user_id', label: 'User ID', hint: 'A SID or UID', advanced: true },
        { name: 'display_name', label: 'Display name', advanced: true },
        { name: 'is_privileged', label: 'Privileged', type: 'bool', advanced: true },
        { name: 'is_service_account', label: 'Service account', type: 'bool', advanced: true },
        {
            name: 'account_created',
            label: 'Account created',
            type: 'instant',
            hint: 'With an offset',
            advanced: true,
        },
        {
            name: 'account_last_login',
            label: 'Last login',
            type: 'instant',
            hint: 'With an offset',
            advanced: true,
        },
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
            advanced: true,
            hint: 'CPE 2.3 string; identifies the product when given.',
        },
        { name: 'swid', label: 'SWID tag', full: true, advanced: true },
        {
            name: 'languages',
            label: 'Languages',
            type: 'lines',
            advanced: true,
            hint: 'One per line',
        },
    ],
    mutex: [
        { name: 'name', label: 'Name', required: true, full: true, hint: 'Case matters' },
        {
            name: 'host',
            label: 'Host',
            type: 'ref',
            ref: ['host'],
            hint: 'Optional: the Host it was created on',
        },
    ],
    x509_certificate: [
        {
            name: 'sha256',
            label: 'SHA-256 fingerprint',
            required: true,
            full: true,
            hint: '64 hex characters',
        },
        { name: 'sha1', label: 'SHA-1 fingerprint', advanced: true },
        { name: 'serial_number', label: 'Serial number', advanced: true },
        { name: 'subject', label: 'Subject', full: true, advanced: true },
        { name: 'issuer', label: 'Issuer', full: true, advanced: true },
        {
            name: 'not_before',
            label: 'Valid from',
            type: 'instant',
            hint: 'With an offset',
            advanced: true,
        },
        {
            name: 'not_after',
            label: 'Valid until',
            type: 'instant',
            hint: 'With an offset',
            advanced: true,
        },
        {
            name: 'subject_alternative_names',
            label: 'Subject alternative names',
            type: 'lines',
            hint: 'One per line',
            full: true,
            advanced: true,
        },
    ],
    email_address: [
        {
            name: 'value',
            label: 'Address',
            required: true,
            full: true,
            hint: 'For example alice@example.com',
        },
        { name: 'display_name', label: 'Display name', advanced: true },
    ],
    email_message: [
        {
            name: 'message_id',
            label: 'Message-ID',
            full: true,
            hint: 'Needed unless you give a From address. Angle brackets are ignored',
        },
        { name: 'from', label: 'From', type: 'ref', ref: ['email_address'] },
        { name: 'date', label: 'Date', type: 'instant', hint: 'With an offset' },
        { name: 'subject', label: 'Subject', full: true },
        {
            name: 'to',
            label: 'To',
            type: 'refs',
            ref: ['email_address'],
            full: true,
            advanced: true,
        },
        {
            name: 'cc',
            label: 'Cc',
            type: 'refs',
            ref: ['email_address'],
            full: true,
            advanced: true,
        },
        {
            name: 'bcc',
            label: 'Bcc',
            type: 'refs',
            ref: ['email_address'],
            full: true,
            advanced: true,
        },
        { name: 'sender', label: 'Sender', type: 'ref', ref: ['email_address'], advanced: true },
        {
            name: 'attachments',
            label: 'Attachments',
            type: 'refs',
            ref: ['file'],
            full: true,
            advanced: true,
        },
        {
            name: 'received_lines',
            label: 'Received headers',
            type: 'lines',
            full: true,
            hint: 'One Received header per line, newest first',
            advanced: true,
        },
    ],
    registry_key: [
        {
            name: 'host',
            label: 'Host',
            type: 'ref',
            ref: ['host'],
            required: true,
            hint: 'The Host whose registry it is',
        },
        {
            name: 'key',
            label: 'Key',
            required: true,
            full: true,
            hint: 'With the hive, for example HKLM\\Software\\Microsoft\\Windows\\CurrentVersion\\Run',
        },
        {
            name: 'value_name',
            label: 'Value name',
            hint: 'Empty for the key itself',
        },
        { name: 'value_data', label: 'Value data', type: 'textarea', full: true, advanced: true },
        {
            name: 'data_type',
            label: 'Data type',
            type: 'select',
            options: REGISTRY_DATA_TYPES,
            advanced: true,
        },
        {
            name: 'modified_time',
            label: 'Last modified',
            type: 'instant',
            hint: 'With an offset',
            advanced: true,
        },
    ],
    url: [
        {
            name: 'value',
            label: 'URL',
            required: true,
            full: true,
            hint: 'Absolute, for example https://example.com/path',
        },
        infrastructureTypes,
    ],
    network_traffic: [
        {
            name: 'src',
            label: 'Source',
            type: 'ref',
            ref: ['ip_address', 'domain_name'],
            hint: 'Optional: an IP Address or Domain Name',
        },
        {
            name: 'dst',
            label: 'Destination',
            type: 'ref',
            ref: ['ip_address', 'domain_name'],
            required: true,
            hint: 'An IP Address or Domain Name',
        },
        { name: 'dst_port', label: 'Destination port', type: 'number' },
        {
            name: 'protocols',
            label: 'Protocols',
            type: 'lines',
            required: true,
            hint: 'One per line, lower case, for example ipv4 then tcp',
            full: true,
        },
        {
            name: 'start',
            label: 'Start',
            type: 'instant',
            required: true,
            hint: 'With an offset',
        },
        { name: 'end', label: 'End', type: 'instant', hint: 'With an offset', advanced: true },
        { name: 'src_port', label: 'Source port', type: 'number', advanced: true },
        { name: 'bytes_out', label: 'Bytes out', type: 'number', advanced: true },
        { name: 'bytes_in', label: 'Bytes in', type: 'number', advanced: true },
        { name: 'packets', label: 'Packets', type: 'number', advanced: true },
    ],
    process: [
        {
            name: 'host',
            label: 'Host',
            type: 'ref',
            ref: ['host'],
            required: true,
            hint: 'The Host it ran on',
        },
        {
            name: 'image',
            label: 'Image',
            type: 'ref',
            ref: ['file'],
            hint: 'The File Observation it was started from',
        },
        {
            name: 'pid',
            label: 'PID',
            type: 'number',
            hint: 'Recycled by the OS, so add the start time',
        },
        {
            name: 'created_time',
            label: 'Started',
            type: 'instant',
            hint: 'With an offset; needed unless a Process GUID is given',
        },
        { name: 'command_line', label: 'Command line', type: 'textarea', full: true },
        {
            name: 'user',
            label: 'User',
            type: 'ref',
            ref: ['user_account'],
            hint: 'The User Account it ran as',
            advanced: true,
        },
        {
            name: 'parent',
            label: 'Parent process',
            type: 'ref',
            ref: ['process'],
            advanced: true,
        },
        {
            name: 'process_guid',
            label: 'Process GUID',
            hint: 'For example the Sysmon ProcessGuid',
            advanced: true,
        },
        { name: 'cwd', label: 'Working directory', full: true, advanced: true },
        {
            name: 'integrity_level',
            label: 'Integrity level',
            type: 'select',
            options: ['untrusted', 'low', 'medium', 'high', 'system'],
            advanced: true,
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
    attributes: Record<string, AttributeValue>;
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
        case 'mutex':
            return text('host') === '' ? '' : `on ${text('host')}`;
        case 'process':
        case 'registry_key':
            return text('host') === '' ? '' : `on ${text('host')}`;
        case 'email_address':
            return text('display_name');
        case 'email_message':
            return text('from') === '' ? '' : `from ${text('from')}`;
        case 'x509_certificate':
            return text('sha256') === ''
                ? ''
                : `sha256 ${text('sha256').slice(0, 6)}…${text('sha256').slice(-4)}`;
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
    attributes: Record<string, AttributeValue>,
): Record<string, string | string[]> {
    const values: Record<string, string | string[]> = {};
    for (const field of kindFields[kind]) {
        const value = attributes[field.name];
        if (field.type === 'tags' || field.type === 'refs') {
            values[field.name] = Array.isArray(value) ? value : [];
        } else if (field.type === 'lines') {
            values[field.name] = Array.isArray(value) ? value.join('\n') : '';
        } else {
            values[field.name] =
                value === null || value === undefined || Array.isArray(value) ? '' : String(value);
        }
    }
    return values;
}

/** The request body: empty strings become null (the server treats them as unset), numbers stay numbers. */
/** The attribute fields of `POST|PATCH /observations`, which Scramble documents from a FormRequest (no generated Data). */
export type AttributePayload = Record<string, string | number | boolean | string[] | null>;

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
        } else if (value === '') {
            body[field.name] = null;
        } else if (field.type === 'lines') {
            const lines = value
                .split('\n')
                .map((line) => line.trim())
                .filter((line) => line !== '');
            body[field.name] = lines.length === 0 ? null : lines;
        } else if (field.type === 'bool') {
            body[field.name] = value === 'true';
        } else {
            body[field.name] = field.type === 'number' ? Number(value) : value;
        }
    }
    return body;
}

export function attributeText(value: AttributeValue | undefined): string {
    if (value === null || value === undefined) {
        return '';
    }
    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }
    return Array.isArray(value) ? value.join(', ') : String(value);
}
