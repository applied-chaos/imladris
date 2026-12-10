import { describe, expect, it } from 'vitest';
import { isCurrent, type Section, sectionHref, sections, settingsTabs, topNav } from './nav';

describe('topNav', () => {
    it('has unique ids and keeps settings for Admins', () => {
        expect(new Set(topNav.map((item) => item.id)).size).toBe(topNav.length);
        expect(topNav.find((item) => item.id === 'admin')?.adminOnly).toBe(true);
    });

    it('links every settings page once', () => {
        expect(settingsTabs.map((tab) => tab.id)).toEqual(['allowlist', 'agents', 'purges']);
    });
});

describe('Incident sections', () => {
    const find = (id: string): Section => {
        const section = sections.find((s) => s.id === id);
        if (section === undefined) {
            throw new Error(id);
        }
        return section;
    };

    it('has unique ids and builds hrefs under the Incident', () => {
        expect(new Set(sections.map((s) => s.id)).size).toBe(sections.length);
        expect(sectionHref('INC-4', find('overview'))).toBe('/incidents/INC-4');
        expect(sectionHref('INC-4', find('review'))).toBe('/incidents/INC-4/review');
    });

    it('matches the Overview exactly and every other section with the pages below it', () => {
        expect(isCurrent(find('overview'), '/incidents/INC-4')).toBe(true);
        expect(isCurrent(find('overview'), '/incidents/INC-4/evidence')).toBe(false);
        expect(isCurrent(find('evidence'), '/incidents/INC-4/evidence/EVD-2?range=lines:1-2')).toBe(
            true,
        );
        expect(isCurrent(find('assertions'), '/incidents/INC-4/review')).toBe(false);
        expect(isCurrent(find('review'), '/incidents/INC-4/review')).toBe(true);
    });

    it('matches when the URL names the Incident by UUID', () => {
        const id = '0193b9a2-7c1e-7d4a-9f00-0a1b2c3d4e5f';
        expect(isCurrent(find('reports'), `/incidents/${id}/reports/RPT-1`)).toBe(true);
        expect(isCurrent(find('overview'), `/incidents/${id}`)).toBe(true);
    });

    it('marks nothing outside an Incident', () => {
        expect(sections.some((s) => isCurrent(s, '/incidents'))).toBe(false);
        expect(sections.some((s) => isCurrent(s, '/entities/ENT-1'))).toBe(false);
    });
});
