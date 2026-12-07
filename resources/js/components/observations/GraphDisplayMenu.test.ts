import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import GraphDisplayMenu from './GraphDisplayMenu.vue';

function menu(hidden: string[] = [], types: string[] = []) {
    return mount(GraphDisplayMenu, {
        props: {
            kinds: ['host', 'ip_address'],
            availableTypes: ['uses', 'targets'],
            hiddenKinds: new Set(hidden),
            types: new Set(types),
            showVerdicts: true,
        },
        attachTo: document.body,
    });
}

describe('GraphDisplayMenu', () => {
    it('keeps the Kind and Type choices behind one Display button', async () => {
        const wrapper = menu();
        expect(wrapper.find('button').text()).toBe('Display');
        expect(wrapper.find('input').exists()).toBe(false);
        await wrapper.find('button').trigger('click');
        expect(wrapper.find('fieldset legend').text()).toBe('Kinds');
        expect(wrapper.findAll('fieldset')[1]?.find('legend').text()).toBe('Relationship types');
        wrapper.unmount();
    });

    it('hides a kind when it is unticked', async () => {
        const wrapper = menu();
        await wrapper.find('button').trigger('click');
        await wrapper.get('input[name="kind"][value="host"]').setValue(false);
        expect(wrapper.emitted('update:hiddenKinds')?.[0]).toEqual([new Set(['host'])]);
        wrapper.unmount();
    });

    it('limits to the ticked Relationship types and shows Verdicts as asked', async () => {
        const wrapper = menu();
        await wrapper.find('button').trigger('click');
        await wrapper.get('input[name="type"][value="uses"]').setValue(true);
        expect(wrapper.emitted('update:types')?.[0]).toEqual([new Set(['uses'])]);
        await wrapper.get('input[name="verdicts"]').setValue(false);
        expect(wrapper.emitted('update:showVerdicts')?.[0]).toEqual([false]);
        wrapper.unmount();
    });

    it('says on the button how many choices narrow the drawing', () => {
        const wrapper = menu(['host'], ['uses']);
        expect(wrapper.find('button').text()).toBe('Display (2)');
        wrapper.unmount();
    });
});
