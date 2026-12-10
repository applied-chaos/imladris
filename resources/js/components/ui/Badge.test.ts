import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import Badge from './Badge.vue';

const iconOf = (props: Record<string, unknown>) =>
    mount(Badge, { props, slots: { default: 'Word' } })
        .find('use')
        .attributes('href');

describe('Badge', () => {
    it('pairs every semantic tone with an icon, so colour never carries a state alone', () => {
        expect(iconOf({ tone: 'ok' })).toBe('/icons.svg#check');
        expect(iconOf({ tone: 'bad' })).toBe('/icons.svg#alert-octagon');
        expect(iconOf({ tone: 'proposed' })).toBe('/icons.svg#s-proposed');
    });

    it('keeps a given icon, and adds none to plain labels', () => {
        expect(iconOf({ tone: 'ok', icon: 'key' })).toBe('/icons.svg#key');
        expect(
            mount(Badge, { props: { tone: 'plain' }, slots: { default: 'Server' } })
                .find('use')
                .exists(),
        ).toBe(false);
    });
});
