import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ConfidenceInput from './ConfidenceInput.vue';

function mountWith(value: number | null) {
    const wrapper = mount(ConfidenceInput, {
        props: {
            modelValue: value,
            id: 'conf',
            'onUpdate:modelValue': (v: number | null) => wrapper.setProps({ modelValue: v }),
        },
    });
    return wrapper;
}

const pressed = (wrapper: ReturnType<typeof mountWith>) =>
    wrapper.findAll('button[aria-pressed="true"]').map((b) => b.text());

describe('ConfidenceInput', () => {
    it('edits a 0 to 100 score in a number field carrying the field id', async () => {
        const wrapper = mountWith(null);
        const input = wrapper.find('input#conf');
        expect(input.attributes('type')).toBe('number');
        expect(input.attributes('min')).toBe('0');
        expect(input.attributes('max')).toBe('100');

        await input.setValue('62');
        expect(wrapper.props('modelValue')).toBe(62);
    });

    it('reads an empty field as no confidence', async () => {
        const wrapper = mountWith(40);
        await wrapper.find('input').setValue('');
        expect(wrapper.props('modelValue')).toBeNull();
    });

    it('sets a representative score from a preset', async () => {
        const wrapper = mountWith(null);
        await wrapper
            .findAll('button')
            .find((b) => b.text() === 'High')
            ?.trigger('click');
        expect(wrapper.props('modelValue')).toBe(85);
        expect((wrapper.find('input').element as HTMLInputElement).value).toBe('85');
    });

    it('marks the preset whose STIX band holds the score', async () => {
        expect(pressed(mountWith(62))).toEqual(['Med']);
        expect(pressed(mountWith(29))).toEqual(['Low']);
        expect(pressed(mountWith(70))).toEqual(['High']);
        expect(pressed(mountWith(null))).toEqual([]);
        expect(pressed(mountWith(0))).toEqual([]);
    });

    it('never submits the form from a preset', () => {
        const wrapper = mountWith(null);
        expect(wrapper.findAll('button').map((b) => b.attributes('type'))).toEqual([
            'button',
            'button',
            'button',
        ]);
    });
});
