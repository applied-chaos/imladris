import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CitationFields from './CitationFields.vue';
import { emptyCitation } from './citations';

const evidence = [{ code: 'EV-001', title: 'Disk image', sha256: 'a'.repeat(64) }];

describe('CitationFields', () => {
    it('gives every Citation its own stance group even without a prefix', () => {
        const wrapper = mount(CitationFields, {
            props: { modelValue: [emptyCitation('EV-001'), emptyCitation('EV-001')], evidence },
        });
        const names = wrapper
            .findAll('input[type="radio"]')
            .map((input) => input.attributes('name'));

        expect(names).not.toContain(undefined);
        expect(names.join()).not.toContain('undefined');
        expect(new Set(names).size).toBe(2);
    });

    it('adds a Citation starting from the first Evidence', async () => {
        const wrapper = mount(CitationFields, {
            props: {
                modelValue: [],
                evidence,
                'onUpdate:modelValue': (v: unknown) => wrapper.setProps({ modelValue: v as never }),
            },
        });
        await wrapper.find('button').trigger('click');

        expect(wrapper.text()).toContain('Citation 1');
    });
});
