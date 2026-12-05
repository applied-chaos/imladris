import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import RecordPicker from './RecordPicker.vue';

const choices = [
    { code: 'HO-001', name: 'web-01', kind: 'host' },
    { code: 'HO-002', name: 'db-01', kind: 'host' },
] as App.Data.ObservationChoiceData[];

function make(modelValue: string) {
    const wrapper = mount(RecordPicker, {
        props: {
            id: 'p',
            choices,
            label: 'Host',
            optional: true,
            modelValue,
            'onUpdate:modelValue': (v: unknown) => wrapper.setProps({ modelValue: v as string }),
        },
    });
    return wrapper;
}

describe('RecordPicker', () => {
    it('searches by name and stores the code', async () => {
        const wrapper = make('');
        await wrapper.find('input').setValue('db');
        const options = wrapper.findAll('[role="option"]');
        expect(options).toHaveLength(1);
        await options[0]?.trigger('mousedown');
        expect(wrapper.props('modelValue')).toBe('HO-002');
        expect(wrapper.find('.chip').text()).toContain('db-01');
    });

    it('clears the chosen record', async () => {
        const wrapper = make('HO-001');
        await wrapper.find('.chip-x').trigger('click');
        expect(wrapper.props('modelValue')).toBe('');
        expect(wrapper.find('input').exists()).toBe(true);
    });

    it('does not require the input when optional', () => {
        expect(make('').find('input').attributes('required')).toBeUndefined();
    });
});
