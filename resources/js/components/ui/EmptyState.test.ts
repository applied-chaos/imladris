import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import EmptyState from './EmptyState.vue';

describe('EmptyState', () => {
    it('titles itself with an h2 by default, so it sits right under the page h1', () => {
        const wrapper = mount(EmptyState, { props: { title: 'No Assertions yet' } });
        expect(wrapper.find('h2').text()).toBe('No Assertions yet');
        expect(wrapper.find('h3').exists()).toBe(false);
    });

    it('takes a lower level inside a titled section', () => {
        const wrapper = mount(EmptyState, { props: { title: 'No links', level: 3 } });
        expect(wrapper.find('h3').text()).toBe('No links');
        expect(wrapper.find('h2').exists()).toBe(false);
    });
});
