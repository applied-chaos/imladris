import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ListPager from './ListPager.vue';

const get = vi.fn();
vi.mock('@inertiajs/vue3', () => ({ router: { get: (...args: unknown[]) => get(...args) } }));

afterEach(() => {
    get.mockReset();
    window.history.replaceState(null, '', '/');
});

const button = (wrapper: ReturnType<typeof mount>, label: string) =>
    wrapper.findAll('button').find((b) => b.text() === label);

describe('ListPager', () => {
    it('states the rows shown and the total', () => {
        const wrapper = mount(ListPager, {
            props: { page: { total: 120, offset: 50, limit: 50 } },
        });

        expect(wrapper.text()).toContain('51 to 100 of 120');
    });

    it('opens the next page keeping the filter in the query', async () => {
        window.history.replaceState(
            null,
            '',
            '/incidents/INC-0001/evidence?filter=type%3Alog_extract',
        );
        const wrapper = mount(ListPager, { props: { page: { total: 120, offset: 0, limit: 50 } } });

        await button(wrapper, 'Next')?.trigger('click');

        expect(get).toHaveBeenCalledWith(
            '/incidents/INC-0001/evidence',
            { filter: 'type:log_extract', offset: '50' },
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('drops the offset going back to the first page', async () => {
        window.history.replaceState(
            null,
            '',
            '/incidents/INC-0001/assertions?offset=50&filter=support%3Arefuted',
        );
        const wrapper = mount(ListPager, {
            props: { page: { total: 120, offset: 50, limit: 50 } },
        });

        await button(wrapper, 'Previous')?.trigger('click');

        expect(get).toHaveBeenCalledWith(
            '/incidents/INC-0001/assertions',
            { filter: 'support:refuted' },
            expect.anything(),
        );
    });
});
