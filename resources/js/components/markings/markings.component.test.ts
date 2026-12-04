import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '@/lib/api';
import MarkingPicker from './MarkingPicker.vue';
import MarkingsDialog from './MarkingsDialog.vue';

vi.mock('@/lib/api', async (original) => ({
    ...(await original<typeof import('@/lib/api')>()),
    api: { put: vi.fn() },
}));

const record: App.Data.MarkingsData = {
    code: 'EV-031',
    tlp: 'RED',
    pap: 'AMBER',
    version: 2,
    tlp_inherited: false,
    pap_inherited: true,
};

function open(mayLoosen: boolean) {
    return mount(MarkingsDialog, {
        props: { open: true, incident: 'INC-0001', record, mayLoosen },
        attachTo: document.body,
    });
}

const radio = (value: string, kind: 'TLP' | 'PAP') =>
    Array.from(document.querySelectorAll<HTMLInputElement>('.marking-picker'))
        .find((f) => f.querySelector('legend')?.textContent === kind)
        ?.querySelector<HTMLInputElement>(`input[value="${value}"]`);

describe('MarkingPicker', () => {
    it('locks options looser than the current marking unless the person may loosen', () => {
        const strict = mount(MarkingPicker, {
            props: {
                kind: 'TLP',
                modelValue: 'AMBER+STRICT',
                current: 'AMBER+STRICT',
                mayLoosen: false,
            },
        });
        const disabled = strict
            .findAll('input')
            .filter((i) => i.attributes('disabled') !== undefined)
            .map((i) => i.element.value);
        expect(disabled).toEqual(['CLEAR', 'GREEN', 'AMBER']);
        expect(strict.text()).toContain('Only a Lead can loosen a marking');

        const lead = mount(MarkingPicker, {
            props: {
                kind: 'TLP',
                modelValue: 'AMBER+STRICT',
                current: 'AMBER+STRICT',
                mayLoosen: true,
            },
        });
        expect(lead.findAll('input').every((i) => i.attributes('disabled') === undefined)).toBe(
            true,
        );
    });
});

describe('MarkingsDialog', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        vi.mocked(api.put).mockReset();
    });

    it('offers no save until something changes, and sends only the changed field with the version', async () => {
        vi.mocked(api.put).mockResolvedValue({
            ...record,
            tlp: 'RED',
            pap: 'RED',
            version: 3,
            pap_inherited: false,
        });
        const wrapper = open(false);
        const save = () =>
            Array.from(document.querySelectorAll<HTMLButtonElement>('.dialog-foot button')).find(
                (b) => b.textContent?.includes('Save'),
            );
        expect(save()?.disabled).toBe(true);

        radio('RED', 'PAP')?.click();
        await flushPromises();
        expect(save()?.disabled).toBe(false);
        save()?.click();
        await flushPromises();

        expect(api.put).toHaveBeenCalledWith('/api/incidents/INC-0001/records/EV-031/markings', {
            version: 2,
            pap: 'RED',
        });
        expect(wrapper.emitted('saved')).toHaveLength(1);
    });

    it('makes a Lead confirm a loosening before it can be saved', async () => {
        vi.mocked(api.put).mockResolvedValue({ ...record, tlp: 'AMBER', version: 3 });
        open(true);
        const button = () =>
            Array.from(document.querySelectorAll<HTMLButtonElement>('.dialog-foot button')).find(
                (b) => b.textContent?.includes('Loosen'),
            );

        radio('AMBER', 'TLP')?.click();
        await flushPromises();
        expect(document.body.textContent).toContain('This loosens a marking');
        expect(button()?.textContent).toContain('TLP:AMBER');
        expect(button()?.disabled).toBe(true);

        document.querySelector<HTMLInputElement>('.dialog-body input[type="checkbox"]')?.click();
        await flushPromises();
        button()?.click();
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/incidents/INC-0001/records/EV-031/markings', {
            version: 2,
            tlp: 'AMBER',
        });
    });
});
