import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import Badge from './Badge.vue';
import Dialog from './Dialog.vue';
import Tabs from './Tabs.vue';

describe('Badge', () => {
    it('adds the tone class and the plain variant', () => {
        expect(mount(Badge, { props: { tone: 'warn' } }).classes()).toContain('badge--warn');
        expect(mount(Badge, { props: { tone: 'plain' } }).classes()).toContain('badge--plain');
        expect(mount(Badge).classes()).toEqual(['badge']);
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
