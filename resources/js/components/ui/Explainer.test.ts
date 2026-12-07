import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import Explainer from './Explainer.vue';

describe('Explainer', () => {
    beforeEach(() => localStorage.clear());

    it('shows its one line with a labelled dismiss button', () => {
        const wrapper = mount(Explainer, {
            props: { id: 'tags' },
            slots: { default: 'System Tags are available in every Incident.' },
        });
        expect(wrapper.text()).toContain('System Tags are available in every Incident.');
        expect(wrapper.get('button').attributes('aria-label')).toBe('Dismiss this note');
    });

    it('stays hidden after dismissal, per explainer, in this browser', async () => {
        const first = mount(Explainer, { props: { id: 'tags' }, slots: { default: 'Tags note' } });
        await first.get('button').trigger('click');
        expect(first.find('[role="note"]').exists()).toBe(false);
        expect(localStorage.getItem('imladris:explainer:tags')).toBe('dismissed');

        expect(
            mount(Explainer, { props: { id: 'tags' }, slots: { default: 'Tags note' } })
                .find('[role="note"]')
                .exists(),
        ).toBe(false);
        expect(
            mount(Explainer, {
                props: { id: 'allowlist' },
                slots: { default: 'Allowlist note' },
            }).text(),
        ).toContain('Allowlist note');
    });
});
