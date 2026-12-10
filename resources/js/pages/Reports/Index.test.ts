import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const post = vi.fn(() => Promise.resolve({ reference: 'RPT-1' }));
vi.mock('@/lib/api', () => ({ api: { post }, ApiError: class {} }));
vi.mock('@inertiajs/vue3', () => ({
    router: { get: vi.fn(), visit: vi.fn() },
    Link: defineComponent({
        setup:
            (_, { slots }) =>
            () =>
                h('a', slots.default?.()),
    }),
}));

const { default: ReportsIndex } = await import('./Index.vue');

function reports(conclusions: number) {
    const page = {
        incident: { reference: 'INC-1', capabilities: ['report.publish'] },
        view: {
            report: {
                as_of: '2026-12-10T09:30:00Z',
                conclusions: Array.from({ length: conclusions }, () => ({})),
            },
            markdown: '',
            digest: 'd',
        },
        as_of: null,
        published: [],
    } as unknown as App.Data.ReportPageData;
    return mount(ReportsIndex, {
        props: { page },
        global: {
            stubs: {
                PageHeader: true,
                Explainer: true,
                ReportBody: true,
                Dialog: {
                    props: ['open'],
                    template: '<div v-if="open" role="dialog"><slot /></div>',
                },
            },
        },
    });
}

const publishButton = (wrapper: ReturnType<typeof reports>) =>
    wrapper.findAll('button').find((b) => b.text() === 'Publish this report');

describe('Reports page', () => {
    it('asks before publishing a report with no conclusions, which can never be removed', async () => {
        post.mockClear();
        const wrapper = reports(0);
        await publishButton(wrapper)?.trigger('click');

        expect(post).not.toHaveBeenCalled();
        expect(wrapper.get('[role="dialog"]').text()).toContain('no conclusions');
        await wrapper
            .findAll('[role="dialog"] button')
            .find((b) => b.text() === 'Publish anyway')
            ?.trigger('click');
        expect(post).toHaveBeenCalledOnce();
    });

    it('publishes straight away when the report has conclusions', async () => {
        post.mockClear();
        await publishButton(reports(1))?.trigger('click');
        expect(post).toHaveBeenCalledOnce();
    });
});
