import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import Excerpt from './Excerpt.vue';
import Hash from './Hash.vue';
import RecordView from './RecordView.vue';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ url: '/', props: { incident: { incident: { code: 'INC-0001' } } } }),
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
            section: 'Findings',
            list: '/incidents/INC-0001/findings',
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
        expect(crumbs.find('a').attributes('href')).toBe('/incidents/INC-0001/findings');
        expect(crumbs.find('a').text()).toBe('Findings');
        expect(crumbs.find('[aria-current="page"]').text()).toBe('FD-001');
    });

    it('puts the actions in the header above the split and details in the aside', () => {
        const wrapper = view();
        const head = wrapper.find('.page-head');
        expect(head.find('.actions').text()).toBe('Edit');
        expect(wrapper.find('.main--split').find('.page-head').exists()).toBe(false);
        expect(wrapper.find('aside').attributes('aria-label')).toBe('Finding details');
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

describe('Excerpt', () => {
    const long = 'line one\nline two\nline three\nline four';

    it('clamps a long excerpt to three lines until shown', async () => {
        const wrapper = mount(Excerpt, { props: { text: long } });
        expect(wrapper.find('.excerpt').classes()).toContain('is-clamped');
        await wrapper.find('button').trigger('click');
        expect(wrapper.find('.excerpt').classes()).not.toContain('is-clamped');
        expect(wrapper.find('button').text()).toBe('Hide');
    });

    it('offers no toggle for a short excerpt', () => {
        const wrapper = mount(Excerpt, { props: { text: 'line 2' } });
        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.text()).toBe('line 2');
    });
});

describe('Hash', () => {
    it('shows eight characters and copies the whole hash', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.assign(navigator, { clipboard: { writeText } });
        const sha = 'dff6dd8e64d2aa0b1c2d3e4f5a6b7c8d9e0f1a2b3c4d5e6f7a8b9c0d1e2f3a4b';
        const wrapper = mount(Hash, { props: { value: sha, copy: true } });
        expect(wrapper.find('.hash').text()).toBe('dff6dd8e');
        await wrapper.find('button').trigger('click');
        expect(writeText).toHaveBeenCalledWith(sha);
    });
});
