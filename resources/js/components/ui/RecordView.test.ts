import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import RecordView from './RecordView.vue';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ url: '/', props: {} }),
    Head: defineComponent({ setup: () => () => null }),
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

const view = (props: Record<string, unknown> = {}) =>
    mount(RecordView, {
        props: {
            section: 'Assertions',
            list: '/incidents/INC-0001/assertions',
            code: 'FD-001',
            title: 'The attacker read the database',
            ...props,
        },
        slots: {
            actions: '<button>Edit</button>',
            default: '<p id="body">Body</p>',
            aside: '<p id="details">Details</p>',
        },
    });

describe('RecordView', () => {
    it('leads with a breadcrumb back to its list', () => {
        const crumbs = view().find('nav[aria-label="Breadcrumb"]');
        expect(crumbs.find('a').attributes('href')).toBe('/incidents/INC-0001/assertions');
        expect(crumbs.find('a').text()).toBe('Assertions');
        expect(crumbs.find('[aria-current="page"]').text()).toBe('FD-001');
    });

    it('puts the actions in the header above the split and details in the aside', () => {
        const wrapper = view();
        const head = wrapper.find('.page-head');
        expect(head.find('.actions').text()).toBe('Edit');
        expect(wrapper.find('.main--split').find('.page-head').exists()).toBe(false);
        expect(wrapper.find('aside').attributes('aria-label')).toBe('Assertion details');
        expect(wrapper.find('aside #details').exists()).toBe(true);
        expect(wrapper.find('.main--split > div #body').exists()).toBe(true);
    });

    it('clamps a long title and keeps the full text in its title attribute', () => {
        const h1 = view({ clampTitle: true }).find('h1');
        expect(h1.classes()).toContain('title--clamp');
        expect(h1.attributes('title')).toBe('The attacker read the database');
        expect(h1.find('.code').text()).toBe('FD-001');
    });
});
