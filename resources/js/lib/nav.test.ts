import { describe, expect, it } from 'vitest';
import { pathFor } from './codes';
import { isCurrent, sectionHref, sections, settingsTabs } from './nav';

const find = (id: string) => {
    const section = sections.find((s) => s.id === id);
    if (section === undefined) {
        throw new Error(id);
    }
    return section;
};

describe('sections', () => {
    it('builds hrefs under the Incident', () => {
        expect(sectionHref('INC-0001', find('overview'))).toBe('/incidents/INC-0001');
        expect(sectionHref('INC-0001', find('settings'))).toBe('/incidents/INC-0001/status');
    });

    it('matches the Overview exactly but sections by prefix', () => {
        expect(isCurrent(find('overview'), 'INC-0001', '/incidents/INC-0001')).toBe(true);
        expect(isCurrent(find('overview'), 'INC-0001', '/incidents/INC-0001/evidence')).toBe(false);
        expect(
            isCurrent(find('evidence'), 'INC-0001', '/incidents/INC-0001/evidence/EV-001?x=1'),
        ).toBe(true);
    });

    it('keeps Settings current on every settings tab', () => {
        for (const tab of settingsTabs) {
            expect(isCurrent(find('settings'), 'INC-0001', `/incidents/INC-0001/${tab.path}`)).toBe(
                true,
            );
        }
        expect(isCurrent(find('settings'), 'INC-0001', '/incidents/INC-0001/imports')).toBe(false);
    });

    it('drops All records from the side navigation', () => {
        expect(sections.some((s) => s.path === 'records')).toBe(false);
    });

    it('has unique ids', () => {
        expect(new Set(sections.map((s) => s.id)).size).toBe(sections.length);
    });
});

describe('pathFor', () => {
    it('maps a code to its page', () => {
        expect(pathFor('INC-0001', 'FD-008')).toBe('/incidents/INC-0001/findings/FD-008');
        expect(pathFor('INC-0001', 'HO-014')).toBe('/incidents/INC-0001/observations/HO-014');
        expect(pathFor('INC-0001', 'agent:x')).toBe('/incidents/INC-0001');
    });

    it('never points an Event or Clock Skew at a page that does not exist', () => {
        expect(pathFor('INC-0001', 'EVT-001')).toBe('/incidents/INC-0001/timeline?text=EVT-001');
        expect(pathFor('INC-0001', 'CS-001')).toBe('/incidents/INC-0001');
    });
});
