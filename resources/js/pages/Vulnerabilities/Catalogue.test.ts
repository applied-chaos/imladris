import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

vi.mock('@inertiajs/vue3', () => ({
    router: { get: vi.fn() },
    Link: defineComponent({
        setup:
            (_, { slots }) =>
            () =>
                h('a', slots.default?.()),
    }),
}));

const { default: Catalogue } = await import('./Catalogue.vue');

describe('Vulnerabilities catalogue', () => {
    // A `search` binding in the page must not replace the native <search> landmark.
    it('renders the filter form inside a search landmark', () => {
        const page = mount(Catalogue, {
            props: { vulnerabilities: [], next_cursor: null, filters: { kind: null, q: '' } },
            global: { stubs: { PageHeader: true, Explainer: true } },
        });
        expect(page.find('search form').exists()).toBe(true);
    });
});
