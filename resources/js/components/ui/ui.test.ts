import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { incidentStatus } from '@/lib/states';
import Dialog from './Dialog.vue';
import MarkingBadge from './MarkingBadge.vue';
import StateBadge from './StateBadge.vue';
import Tabs from './Tabs.vue';

describe('StateBadge', () => {
    it('shows label, icon and tone for an Incident Status', () => {
        const badge = mount(StateBadge, { props: { table: incidentStatus, state: 'contained' } });
        expect(badge.text()).toBe('Contained');
        expect(badge.classes()).toContain('badge--warn');
        expect(badge.find('use').attributes('href')).toBe('/icons.svg#shield');
    });

    it('uses the unmodified badge for Closed, as the mockup does', () => {
        expect(
            mount(StateBadge, { props: { table: incidentStatus, state: 'closed' } }).classes(),
        ).toEqual(['badge']);
    });
});

describe('MarkingBadge', () => {
    it('prints the full word and an amber-strict class', () => {
        const badge = mount(MarkingBadge, { props: { kind: 'TLP', value: 'AMBER+STRICT' } });
        expect(badge.text()).toBe('TLP:AMBER+STRICT');
        expect(badge.classes()).toContain('mk--amber-strict');
    });

    it('outlines an inherited marking and says where from', () => {
        const badge = mount(MarkingBadge, {
            props: { kind: 'PAP', value: 'RED', inheritedFrom: 'INC-0031' },
        });
        expect(badge.classes()).toContain('is-inherited');
        expect(badge.attributes('title')).toBe('Inherited from INC-0031');
    });
});

describe('Dialog', () => {
    const host = (open: boolean) =>
        mount(Dialog, {
            props: { open, title: 'New Incident' },
            slots: { default: '<input id="a"><button id="b">Ok</button>' },
            attachTo: document.body,
        });

    it('is labelled by its title and closes on Escape', async () => {
        const wrapper = host(true);
        const dialog = document.querySelector('[role="dialog"]');
        expect(dialog?.getAttribute('aria-modal')).toBe('true');
        expect(
            document.getElementById(dialog?.getAttribute('aria-labelledby') ?? '')?.textContent,
        ).toBe('New Incident');
        dialog?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        expect(wrapper.emitted('close')).toHaveLength(1);
        wrapper.unmount();
    });

    it('wraps Tab from the last control to the first and returns focus on close', async () => {
        const trigger = document.createElement('button');
        document.body.append(trigger);
        trigger.focus();
        const wrapper = host(false);
        await wrapper.setProps({ open: true });
        await nextTick();
        const buttons = Array.from(document.querySelectorAll<HTMLElement>('.dialog button'));
        const last = buttons[buttons.length - 1];
        last?.focus();
        const event = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
        last?.dispatchEvent(event);
        expect(event.defaultPrevented).toBe(true);
        expect(document.activeElement?.tagName).toBe('BUTTON');
        await wrapper.setProps({ open: false });
        expect(document.activeElement).toBe(trigger);
        wrapper.unmount();
        trigger.remove();
    });
});

describe('Tabs', () => {
    it('moves selection with the arrow keys and keeps one tab in the tab order', async () => {
        const wrapper = mount(Tabs, {
            props: {
                tabs: [
                    { id: 'a', label: 'A' },
                    { id: 'b', label: 'B' },
                ],
                label: 'Views',
                modelValue: 'a',
                'onUpdate:modelValue': (v: string) => wrapper.setProps({ modelValue: v }),
            },
            attachTo: document.body,
        });
        const tabs = wrapper.findAll('[role="tab"]');
        expect(tabs.map((t) => t.attributes('tabindex'))).toEqual(['0', '-1']);
        await tabs[0]?.trigger('keydown', { key: 'ArrowRight' });
        await nextTick();
        expect(wrapper.props('modelValue')).toBe('b');
        wrapper.unmount();
    });

    it('puts a class on the tab list without a fragment warning', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => undefined);
        const wrapper = mount(Tabs, {
            props: { tabs: [{ id: 'a', label: 'A' }], label: 'Views', modelValue: 'a' },
            attrs: { class: 'settings-tabs' },
        });
        expect(wrapper.find('.tabs').classes()).toContain('settings-tabs');
        expect(warn).not.toHaveBeenCalled();
        warn.mockRestore();
    });
});
