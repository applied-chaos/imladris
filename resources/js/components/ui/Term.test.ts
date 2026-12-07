import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { glossary } from '@/lib/glossary';
import Term from './Term.vue';

describe('Term', () => {
    it('opens the glossary definition from a button and ties it to the button', async () => {
        const wrapper = mount(Term, { props: { term: 'Export Ceiling' }, attachTo: document.body });
        const button = wrapper.get('button');
        expect(button.text()).toBe('Export Ceiling');
        expect(button.attributes('aria-expanded')).toBe('false');

        await button.trigger('click');
        const pop = wrapper.get(`#${button.attributes('aria-controls')}`);
        expect(pop.text()).toContain(glossary['Export Ceiling']);
        expect(button.attributes('aria-describedby')).toBe(pop.attributes('id'));
        wrapper.unmount();
    });

    it('closes on Escape without letting it reach an enclosing dialog, and keeps focus on the term', async () => {
        let outerSaw = false;
        const host = document.createElement('div');
        host.addEventListener('keydown', () => {
            outerSaw = true;
        });
        document.body.append(host);
        const wrapper = mount(Term, { props: { term: 'Stance' }, attachTo: host });
        const button = wrapper.get('button');
        await button.trigger('click');
        await button.trigger('keydown', { key: 'Escape' });
        expect(wrapper.find('[role="note"]').exists()).toBe(false);
        expect(outerSaw).toBe(false);
        expect(document.activeElement).toBe(button.element);
        wrapper.unmount();
        host.remove();
    });

    it('shows other visible text for the same term', () => {
        expect(
            mount(Term, { props: { term: 'Supported' }, slots: { default: 'Support' } })
                .get('button')
                .text(),
        ).toBe('Support');
    });
});
