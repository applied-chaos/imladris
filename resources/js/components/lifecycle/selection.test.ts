import { describe, expect, it } from 'vitest';
import { citedWarning, eventsHeading, setSection, toggleItem, unticked } from './selection';

const sections: App.Data.ReportEligibleSectionData[] = [
    {
        section: 'findings',
        label: 'Findings',
        items: [
            { code: 'FD-001', label: 'a', selected: true, highlighted: false },
            { code: 'FD-002', label: 'b', selected: false, highlighted: false },
        ],
    },
    {
        section: 'events',
        label: 'Events',
        items: [{ code: 'EVT-001', label: 'c', selected: true, highlighted: true }],
    },
];

describe('selection', () => {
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
        expect(
            eventsHeading({ events_selected: 12, events_total: 840, events_mode: 'highlighted' }),
        ).toBe('12 of 840 Events, Highlighted');
        expect(eventsHeading({ events_selected: 3, events_total: 3, events_mode: 'all' })).toBe(
            '3 of 3 Events',
        );
        expect(citedWarning({ code: 'EVT-001', cited_by: ['FD-004'] })).toBe(
            'EVT-001 is excluded but cited by FD-004; it stays in the footnotes.',
        );
    });
});
