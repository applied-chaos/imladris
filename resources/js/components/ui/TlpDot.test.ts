import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import TlpDot from './TlpDot.vue';

describe('TlpDot', () => {
    it.each([
        ['RED', 'tlp-dot--red'],
        ['AMBER', 'tlp-dot--amber'],
        ['AMBER+STRICT', 'tlp-dot--amber-strict'],
        ['GREEN', 'tlp-dot--green'],
        ['CLEAR', 'tlp-dot--clear'],
    ])('names TLP:%s and takes its colour class', (tlp, cls) => {
        const dot = mount(TlpDot, { props: { tlp } }).find('span');
        expect(dot.classes()).toEqual(['tlp-dot', cls]);
        expect(dot.attributes('role')).toBe('img');
        expect(dot.attributes('aria-label')).toBe(`TLP:${tlp}`);
        expect(dot.attributes('title')).toBe(`TLP:${tlp}`);
    });
});
