import { expect, it, describe as suite } from 'vitest';
import {
    attributeText,
    confidenceScore,
    describe,
    kindFields,
    kindLabel,
    kinds,
    payloadFrom,
    valuesFrom,
} from './kinds';

suite('kinds', () => {
    it('has a field list and a label for every Kind', () => {
        for (const kind of kinds) {
            expect(kindLabel[kind]).toBeTruthy();
            expect(kindFields[kind].length).toBeGreaterThan(0);
        }
    });

    it('sends scores inside the band of their label', () => {
        expect(confidenceScore.none).toBe(0);
        expect(confidenceScore.low).toBeGreaterThanOrEqual(1);
        expect(confidenceScore.low).toBeLessThan(30);
        expect(confidenceScore.med).toBeGreaterThanOrEqual(30);
        expect(confidenceScore.med).toBeLessThan(70);
        expect(confidenceScore.high).toBeGreaterThanOrEqual(70);
    });

    it('describes a File by a shortened hash', () => {
        const sha = `5d1e07${'0'.repeat(54)}9a3c`;
        expect(describe({ kind: 'file', attributes: { sha256: sha } })).toBe('sha256 5d1e07…9a3c');
        expect(describe({ kind: 'service', attributes: { host: 'HO-003' } })).toBe('on HO-003');
    });

    it('round-trips Software languages as lines and keeps the CPE behind the disclosure', () => {
        expect(
            kindFields.software.filter((field) => !field.advanced).map((field) => field.name),
        ).toEqual(['name', 'vendor', 'product_version']);
        const values = valuesFrom('software', { name: 'OpenSSH', languages: ['C', 'Python'] });
        expect(values.languages).toBe('C\nPython');
        expect(
            payloadFrom('software', { ...values, languages: 'C\n Python \n' }).languages,
        ).toEqual(['C', 'Python']);
    });

    it('shows only identifying fields for the new Kinds up front', () => {
        const shown = (kind: (typeof kinds)[number]): string[] =>
            kindFields[kind].filter((f) => !f.advanced).map((f) => f.name);
        expect(shown('mutex')).toEqual(['name', 'host']);
        expect(shown('x509_certificate')).toEqual(['sha256']);
        expect(shown('registry_key')).toEqual(['host', 'key', 'value_name']);
        expect(shown('url')).toEqual(['value']);
        expect(kindFields.url.find((f) => f.name === 'value')?.required).toBe(true);
        expect(kindFields.registry_key.find((f) => f.name === 'host')?.required).toBe(true);
        expect(shown('network_traffic')).toEqual(['src', 'dst', 'dst_port', 'protocols', 'start']);
        expect(kindFields.network_traffic.find((f) => f.name === 'dst')?.ref).toEqual([
            'ip_address',
            'domain_name',
        ]);
        expect(payloadFrom('network_traffic', { protocols: 'ipv4\ntcp ' })).toMatchObject({
            protocols: ['ipv4', 'tcp'],
        });
        expect(shown('email_address')).toEqual(['value']);
        expect(shown('email_message')).toEqual(['message_id', 'from', 'date', 'subject']);
        expect(shown('user_account')).toEqual(['account_type', 'login']);
        expect(kindFields.x509_certificate.find((f) => f.name === 'sha256')?.required).toBe(true);
    });

    it('discloses Process fields progressively and restricts its references', () => {
        const fields = kindFields.process;
        const shown = fields.filter((f) => !f.advanced).map((f) => f.name);
        expect(shown).toEqual(['host', 'image', 'pid', 'created_time', 'command_line']);
        const field = (name: string) => fields.find((f) => f.name === name);
        expect(field('host')).toMatchObject({ required: true, type: 'ref', ref: ['host'] });
        expect(field('image')).toMatchObject({ type: 'ref', ref: ['file'] });
        expect(field('user')).toMatchObject({ type: 'ref', ref: ['user_account'], advanced: true });
        expect(field('parent')).toMatchObject({ type: 'ref', ref: ['process'], advanced: true });
        expect(field('pid')?.type).toBe('number');
        expect(field('integrity_level')?.options).toEqual([
            'untrusted',
            'low',
            'medium',
            'high',
            'system',
        ]);
        expect(
            payloadFrom('process', { ...valuesFrom('process', {}), pid: '4242', host: 'HO-001' }),
        ).toMatchObject({ pid: 4242, host: 'HO-001', image: null });
        expect(describe({ kind: 'process', attributes: { host: 'HO-001' } })).toBe('on HO-001');
    });

    it('round-trips lists and booleans through the form', () => {
        const values = valuesFrom('user_account', {
            account_type: 'windows-domain',
            login: 'a',
            is_privileged: true,
        });
        expect(values.is_privileged).toBe('true');
        expect(
            payloadFrom('user_account', { ...values, is_service_account: 'false' }),
        ).toMatchObject({ is_privileged: true, is_service_account: false, user_id: null });

        const host = valuesFrom('host', {
            name: 'h',
            mac_addresses: ['00:1a:2b:3c:4d:5e', '00:1a:2b:3c:4d:5f'],
        });
        expect(host.mac_addresses).toBe('00:1a:2b:3c:4d:5e\n00:1a:2b:3c:4d:5f');
        expect(
            payloadFrom('host', { ...host, mac_addresses: ' aa:bb:cc:dd:ee:ff \n\n' }),
        ).toMatchObject({ mac_addresses: ['aa:bb:cc:dd:ee:ff'] });
        expect(payloadFrom('host', { ...host, mac_addresses: '' })).toMatchObject({
            mac_addresses: null,
        });
    });

    it('round-trips Email Message recipient lists as code arrays', () => {
        const values = valuesFrom('email_message', { from: 'EA-001', to: ['EA-002', 'EA-003'] });
        expect(values.to).toEqual(['EA-002', 'EA-003']);
        expect(values.cc).toEqual([]);
        expect(payloadFrom('email_message', values)).toMatchObject({
            from: 'EA-001',
            to: ['EA-002', 'EA-003'],
            cc: [],
            message_id: null,
        });
    });

    it('reads attributes as text', () => {
        expect(attributeText(true)).toBe('Yes');
        expect(attributeText(['a', 'b'])).toBe('a, b');
        expect(attributeText(null)).toBe('');
        expect(describe({ kind: 'mutex', attributes: { host: 'HO-001' } })).toBe('on HO-001');
    });
});
