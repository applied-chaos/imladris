import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ConflictDialog from './ConflictDialog.vue';

const props = {
    open: true,
    noun: 'Finding',
    code: 'FD-009',
    fields: [
        { key: 'statement', label: 'Statement' },
        { key: 'confidence', label: 'Confidence', kind: 'scalar' as const },
    ],
    base: { statement: 'a', confidence: 60 },
    mine: { statement: 'a', confidence: 75 },
    current: { statement: 'a b', confidence: 60 },
    baseVersion: 3,
    currentVersion: 4,
    currentBy: 'm.arden',
};

describe('ConflictDialog', () => {
    it('labels who changed what and emits reapply with the current version', async () => {
        const wrapper = mount(ConflictDialog, { props, attachTo: document.body });
        const text = document.body.textContent ?? '';
        expect(text).toContain('FD-009 changed while you were editing');
        expect(text).toContain('Only you changed');
        expect(text).toContain('Only they changed');
        const reapply = Array.from(document.body.querySelectorAll('button')).find((b) =>
            b.textContent?.includes('Reapply'),
        );
        reapply?.click();
        expect(wrapper.emitted('reapply')).toEqual([[{ statement: 'a b', confidence: 75 }, 4]]);
        wrapper.unmount();
    });

    it('emits keep and close', () => {
        const wrapper = mount(ConflictDialog, { props, attachTo: document.body });
        Array.from(document.body.querySelectorAll('button'))
            .find((b) => b.textContent?.includes('Keep current'))
            ?.click();
        expect(wrapper.emitted('keep')).toHaveLength(1);
        wrapper.unmount();
    });
});
