import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FootnoteRefs from './FootnoteRefs.vue';

const range = (from: number, to: number): number[] =>
    Array.from({ length: to - from + 1 }, (_, i) => from + i);

describe('FootnoteRefs', () => {
    it('shows a long run of footnotes as one range linked to its first note', () => {
        const wrapper = mount(FootnoteRefs, { props: { notes: range(1, 3542) } });
        const links = wrapper.findAll('a');
        expect(links).toHaveLength(1);
        expect(links[0]?.text()).toBe('1–3542');
        expect(links[0]?.attributes('href')).toBe('#fn1');
    });

    it('shows the first ten runs and a toggle for the rest', async () => {
        const odd = range(0, 24).map((i) => i * 2 + 1);
        const wrapper = mount(FootnoteRefs, { props: { notes: odd } });
        expect(wrapper.findAll('a')).toHaveLength(10);
        const more = wrapper.get('button');
        expect(more.text()).toBe('+15 more');
        await more.trigger('click');
        expect(wrapper.findAll('a')).toHaveLength(25);
        expect(wrapper.get('button').text()).toBe('Show fewer');
    });

    it('has no toggle when the runs fit', () => {
        const wrapper = mount(FootnoteRefs, { props: { notes: [2, 3, 9] } });
        expect(wrapper.findAll('a').map((a) => a.text())).toEqual(['2–3', '9']);
        expect(wrapper.find('button').exists()).toBe(false);
    });
});
