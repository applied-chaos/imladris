import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import UploadProgress from './UploadProgress.vue';

const base = { name: 'bundle.json', size: 55_000_000 };

describe('UploadProgress', () => {
    it('names the file and size, with a bare file shown before sending', () => {
        const wrapper = mount(UploadProgress, { props: { ...base, stage: 'ready' } });
        expect(wrapper.text()).toContain('bundle.json');
        expect(wrapper.text()).toContain('55 MB');
        expect(wrapper.text()).toContain('Ready to send');
        expect(wrapper.find('[role="progressbar"]').exists()).toBe(false);
    });

    it('reports a determinate progressbar while uploading', () => {
        const wrapper = mount(UploadProgress, {
            props: { ...base, stage: 'uploading', loaded: 27_500_000, cancellable: true },
        });
        const bar = wrapper.get('[role="progressbar"]');
        expect(bar.attributes('aria-valuenow')).toBe('50');
        expect(bar.attributes('aria-valuemin')).toBe('0');
        expect(bar.attributes('aria-valuemax')).toBe('100');
        expect(wrapper.text()).toContain('27.5 MB of 55 MB, 50%');
        expect(wrapper.get('.upload-stage').attributes('aria-live')).toBe('polite');
    });

    it('clamps bytes past the file size', () => {
        const wrapper = mount(UploadProgress, {
            props: { ...base, stage: 'uploading', loaded: 99_000_000 },
        });
        expect(wrapper.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('100');
    });

    it('offers Cancel only while uploading and emits it', async () => {
        const uploading = mount(UploadProgress, {
            props: { ...base, stage: 'uploading', cancellable: true },
        });
        await uploading.get('button').trigger('click');
        expect(uploading.emitted('cancel')).toHaveLength(1);
        const processing = mount(UploadProgress, {
            props: { ...base, stage: 'processing', cancellable: true },
        });
        expect(processing.find('button').exists()).toBe(false);
    });

    it('is indeterminate once the server has the bytes', () => {
        for (const stage of ['processing', 'queued', 'running', 'verifying'] as const) {
            const wrapper = mount(UploadProgress, { props: { ...base, stage, loaded: base.size } });
            const bar = wrapper.get('[role="progressbar"]');
            expect(bar.attributes('aria-valuenow')).toBeUndefined();
            expect(bar.classes()).toContain('progress--busy');
        }
    });

    it('shows the server message on failure and a full bar on done', () => {
        const failed = mount(UploadProgress, {
            props: { ...base, stage: 'failed', loaded: 1_000_000, message: 'Not a STIX bundle.' },
        });
        expect(failed.text()).toContain('Failed');
        expect(failed.text()).toContain('Not a STIX bundle.');
        const done = mount(UploadProgress, { props: { ...base, stage: 'done' } });
        expect(done.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('100');
    });
});
