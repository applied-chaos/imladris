import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ClockSkewPanel from './ClockSkewPanel.vue';

const skew: App.Data.SkewData = {
    code: 'CS-001',
    review_state: 'accepted',
    host: { code: 'HO-003', kind: 'host', name: 'fs-fin-01' },
    offset_seconds: 94,
    label: '+1m34s',
    note: '',
    evidence: ['EV-031'],
    recorded_by: 'j.okafor',
    recorded_at: '2026-12-01T18:02:00Z',
    version: 4,
    tlp: 'AMBER',
    pap: 'AMBER',
    tlp_inherited: true,
    pap_inherited: true,
    tags: [{ name: 'clock-drift', color: null, scope: 'incident' }],
};

const props = { incident: 'INC-0031', host: 'HO-003', skew, canWrite: true };

afterEach(() => vi.restoreAllMocks());

describe('ClockSkewPanel', () => {
    it('shows the Clock Skew with its Evidence', () => {
        const text = mount(ClockSkewPanel, { props }).text();
        expect(text).toContain('CS-001 +1 m 34 s');
        expect(text).toContain('EV-031');
    });

    it('shows Tags and an editor only with write access', () => {
        expect(
            mount(ClockSkewPanel, { props }).find('input[aria-label="Add a Tag"]').exists(),
        ).toBe(true);
        const viewer = mount(ClockSkewPanel, { props: { ...props, canWrite: false } });
        expect(viewer.text()).toContain('clock-drift');
        expect(viewer.find('input[aria-label="Add a Tag"]').exists()).toBe(false);
    });

    it('offers no write buttons to a Viewer and an empty state without a Clock Skew', () => {
        const viewer = mount(ClockSkewPanel, { props: { ...props, canWrite: false } });
        expect(viewer.find('button').exists()).toBe(false);
        const none = mount(ClockSkewPanel, { props: { ...props, skew: null } });
        expect(none.text()).toContain('No Clock Skew on HO-003');
    });

    it('clears with the version it read and tells the page to reload', async () => {
        const fetch = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));
        vi.stubGlobal('fetch', fetch);
        const wrapper = mount(ClockSkewPanel, { props });
        await wrapper
            .findAll('button')
            .find((b) => b.text() === 'Clear')
            ?.trigger('click');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        expect(fetch.mock.calls[0]?.[0]).toBe(
            '/api/incidents/INC-0031/hosts/HO-003/clock-skew?version=4',
        );
        expect(fetch.mock.calls[0]?.[1]).toMatchObject({ method: 'DELETE' });
    });
});
