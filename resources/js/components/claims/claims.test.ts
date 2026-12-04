import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CitationList from './CitationList.vue';
import { codesIn, findingSupportKey, nodeLook, type SupportNode } from './claims';
import SupportTree from './SupportTree.vue';

const node = (
    code: string,
    end: SupportNode['end'],
    children: SupportNode[] = [],
    counted = true,
    kind: SupportNode['kind'] = 'relationship',
): SupportNode => ({
    code,
    kind,
    label: code,
    counted,
    end,
    children,
});

describe('support chain looks', () => {
    it('leaves the verdict to the server for a claim mid-chain', () => {
        const look = nodeLook(node('RL-1', null, [node('EV-1', 'evidence', [], true, 'evidence')]));
        expect(look).toMatchObject({ icon: 'st-context', text: 'Relationship' });
        expect(nodeLook(node('EV-1', 'evidence', [], true, 'evidence')).icon).toBe('s-supported');
    });

    it('shows a Finding broken only by a cycle as Cycle', () => {
        expect(findingSupportKey({ state: 'unsupported', problems: ['cycle'] })).toBe('cycle');
        expect(
            findingSupportKey({ state: 'unsupported', problems: ['cycle', 'no_evidence'] }),
        ).toBe('unsupported');
        expect(findingSupportKey({ state: 'supported', problems: [] })).toBe('supported');
    });

    it('words each way a branch can end', () => {
        expect(nodeLook(node('RL-1', 'proposed', [], false))).toMatchObject({
            icon: 's-proposed',
            proposed: true,
            text: 'Proposed, not counted',
        });
        expect(nodeLook(node('RL-1', 'rejected')).icon).toBe('s-rejected');
        expect(nodeLook(node('FD-1', 'cycle', [], true, 'finding')).text).toBe('Cycle');
        expect(nodeLook(node('EVT-1', 'no_evidence', [], true, 'event')).text).toBe(
            'Event, no Evidence',
        );
    });

    it('finds codes in a sentence', () => {
        expect(codesIn('FD-014, RL-038 and EVT-113 not Supported')).toEqual([
            'FD-014',
            'RL-038',
            'EVT-113',
        ]);
    });
});

describe('SupportTree', () => {
    it('lists proposed branches and refutations beside the supporting chain', () => {
        const tree = node(
            'FD-007',
            null,
            [
                node('EV-014', 'evidence', [], true, 'evidence'),
                node('FD-004', 'proposed', [], false, 'finding'),
            ],
            true,
            'finding',
        );
        const wrapper = mount(SupportTree, {
            props: {
                node: tree,
                refutedBy: [{ code: 'EV-022', kind: 'evidence', label: 'password rotated' }],
                label: 'Support chain of FD-007',
            },
        });

        expect(wrapper.get('ul.tree').attributes('aria-label')).toBe('Support chain of FD-007');
        expect(wrapper.text()).toContain('EV-014');
        expect(wrapper.text()).toContain('Proposed, not counted');
        expect(wrapper.text()).toContain('Refutes: password rotated');
        expect(wrapper.find('.node.is-proposed .code').text()).toBe('FD-004');
    });
});

describe('CitationList', () => {
    const citation = (
        over: Partial<App.Data.FindingCitationData>,
    ): App.Data.FindingCitationData => ({
        id: 'c1',
        target: 'EV-014',
        kind: 'evidence',
        stance: 'supports',
        label: 'VPN log',
        note: 'vpn-auth.log',
        locator: 'lines 1-2',
        excerpt: 'ACCEPT user=svc',
        sha256: 'a'.repeat(64),
        restricted: false,
        cited_by: 'a',
        cited_at: '2026-12-01T00:00:00Z',
        review_state: 'accepted',
        author: 'a',
        author_kind: 'human',
        version: 1,
        ...over,
    });

    it('never hides a proposed or refuting Citation and says what each one is', () => {
        const wrapper = mount(CitationList, {
            props: {
                caption: 'Citations of FD-001',
                incident: 'INC-0001',
                canWrite: true,
                ends: { 'RL-1': 'no_evidence' },
                citations: [
                    citation({}),
                    citation({ id: 'c2', target: 'EV-022', stance: 'refutes' }),
                    citation({
                        id: 'c3',
                        target: 'RL-1',
                        kind: 'relationship',
                        sha256: null,
                        review_state: 'proposed',
                        label: 'a communicates-with b',
                        note: '',
                    }),
                ],
            },
        });
        const rows = wrapper.findAll('tbody tr');

        expect(rows).toHaveLength(3);
        expect(rows[1]?.text()).toContain('Refutes');
        expect(rows[2]?.text()).toContain('Proposed');
        expect(rows[2]?.text()).toContain('Not counted until accepted');
        expect(rows[2]?.text()).toContain('Review');
        expect(wrapper.findAll('button[aria-label^="Withdraw Citation"]')).toHaveLength(3);
    });

    it('offers no Withdraw to a reader and flags an empty list', () => {
        const wrapper = mount(CitationList, {
            props: { caption: 'x', incident: 'INC-0001', canWrite: false, ends: {}, citations: [] },
        });

        expect(wrapper.text()).toContain('cites nothing yet');
        expect(wrapper.find('button').exists()).toBe(false);
    });
});
