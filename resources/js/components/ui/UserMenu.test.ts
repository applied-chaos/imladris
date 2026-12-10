import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { signOut } from '@/lib/session';
import UserMenu from './UserMenu.vue';

vi.mock('@/lib/session', () => ({ signOut: vi.fn(() => Promise.resolve()) }));

const user: App.Data.PrincipalData = {
    id: 'u1',
    username: 'j.okafor',
    display_name: 'Jo Okafor',
    is_admin: false,
    kind: 'person',
    avatar_url: null,
};

const link = { props: ['href'], template: '<a :href="href"><slot /></a>' };
const open = async (props: Partial<App.Data.PrincipalData> = {}) => {
    const wrapper = mount(UserMenu, {
        props: { user: { ...user, ...props }, roleLabel: 'Lead' },
        global: { stubs: { Link: link } },
        attachTo: document.body,
    });
    await wrapper.get('button[aria-haspopup="menu"]').trigger('click');
    return wrapper;
};

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('UserMenu', () => {
    it('shows initials without a picture and the image with one', async () => {
        const plain = await open();
        expect(plain.get('button[aria-haspopup="menu"] .avatar').text()).toBe('JO');
        plain.unmount();

        const pictured = await open({ avatar_url: '/avatars/u1/abc' });
        expect(pictured.get('button[aria-haspopup="menu"] .avatar img').attributes('src')).toBe(
            '/avatars/u1/abc',
        );
        pictured.unmount();
    });

    it('names the person and offers User settings and Sign out', async () => {
        const wrapper = await open();
        const menu = wrapper.get('[role="menu"]');

        expect(menu.get('.menu-head').text()).toContain('Jo Okafor');
        expect(menu.get('.menu-head').text()).toContain('j.okafor');
        expect(menu.findAll('[role="menuitem"]').map((item) => item.text())).toEqual([
            'User settings',
            'Sign out',
        ]);
        expect(menu.get('a[role="menuitem"]').attributes('href')).toBe('/account');
        wrapper.unmount();
    });

    it('signs out through the session helper and closes', async () => {
        const wrapper = await open();
        const items = wrapper.findAll('[role="menuitem"]');
        await items[1]?.trigger('click');

        expect(signOut).toHaveBeenCalledOnce();
        expect(wrapper.find('[role="menu"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('closes on Escape and returns focus to the trigger', async () => {
        const wrapper = await open();
        await nextTick();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await nextTick();

        expect(wrapper.find('[role="menu"]').exists()).toBe(false);
        expect(document.activeElement).toBe(wrapper.get('button[aria-haspopup="menu"]').element);
        wrapper.unmount();
    });

    it('moves focus to the first item on open and through items with the arrow keys', async () => {
        const wrapper = await open();
        await nextTick();
        const items = wrapper.findAll('[role="menuitem"]');
        expect(document.activeElement).toBe(items[0]?.element);

        await wrapper.get('[role="menu"]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(items[1]?.element);
        wrapper.unmount();
    });
});
