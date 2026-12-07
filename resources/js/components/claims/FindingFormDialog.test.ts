import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn(async () => ({ code: 'FD-004' }));
vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    isStale: () => false,
    api: { post, patch: vi.fn(), get: vi.fn() },
}));

const { default: FindingFormDialog } = await import('./FindingFormDialog.vue');

describe('FindingFormDialog', () => {
    it('states a Finding with the confidence typed into the shared control', async () => {
        const wrapper = mount(FindingFormDialog, {
            props: { open: true, incident: 'INC-0031' },
            attachTo: document.body,
        });
        const body = new DOMWrapper(document.body);
        await body.find('input[maxlength="300"]').setValue('fs-01 was entered over RDP');
        await body.find('input[type="number"]').setValue('72');
        await body.find('form').trigger('submit');
        await flushPromises();

        expect(post).toHaveBeenCalledWith(
            '/api/incidents/INC-0031/findings',
            expect.objectContaining({ confidence: 72 }),
        );
        expect(body.find('[aria-label="Confidence presets"]').exists()).toBe(true);
        wrapper.unmount();
    });
});
