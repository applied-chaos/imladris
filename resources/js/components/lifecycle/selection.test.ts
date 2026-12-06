import { describe, expect, it } from 'vitest';
import {
    applyQuick,
    citedWarning,
    eventsHeading,
    findingOrder,
    moveFinding,
    setSection,
    toggleItem,
    unticked,
} from './selection';

const sections: App.Data.ReportEligibleSectionData[] = [
    {
        section: 'findings',
        label: 'Findings',
        quick: [],
        items: [
            { code: 'FD-001', label: 'a', selected: true, highlighted: false },
            { code: 'FD-002', label: 'b', selected: false, highlighted: false },
        ],
    },
    {
        section: 'events',
        label: 'Events',
        quick: [],
        items: [{ code: 'EVT-001', label: 'c', selected: true, highlighted: true }],
    },
];

describe('selection', () => {
    it('moves a Finding and reports the order', () => {
        const moved = moveFinding(sections, 'FD-002', -1);
        expect(findingOrder(moved)).toEqual(['FD-002', 'FD-001']);
        expect(findingOrder(moveFinding(moved, 'FD-002', -1))).toEqual(['FD-002', 'FD-001']);
        expect(moveFinding(sections, 'EVT-001', 1)).toEqual(sections);
    });

    it('ticks exactly the codes of a quick-select in one section', () => {
        const next = applyQuick(sections, 'findings', {
            kind: 'tag',
            name: 'x',
            codes: ['FD-002'],
        });
        expect(unticked(next)).toEqual(['FD-001']);
        expect(next[1]).toEqual(sections[1]);
    });

    it('lists unticked codes', () => {
        expect(unticked(sections)).toEqual(['FD-002']);
    });

    it('sets one section only', () => {
        expect(unticked(setSection(sections, 'events', false))).toEqual(['FD-002', 'EVT-001']);
        expect(unticked(setSection(sections, 'findings', true))).toEqual([]);
    });

    it('toggles an item', () => {
        expect(unticked(toggleItem(sections, 'FD-001'))).toEqual(['FD-001', 'FD-002']);
    });

    it('words the Events heading and warning', () => {
        expect(eventsHeading({ events_total: 840 }, 'highlighted', 12)).toBe(
            '12 of 840 Events, Highlighted',
        );
        expect(eventsHeading({ events_total: 3 }, 'all', 3)).toBe('3 of 3 Events');
        expect(citedWarning({ code: 'EVT-001', cited_by: ['FD-004'] })).toBe(
            'EVT-001 is excluded but cited by FD-004; it stays in the footnotes.',
        );
    });
});
