import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RowTags from './RowTags.vue';
import TagChips from './TagChips.vue';
import TagEditor from './TagEditor.vue';

const tags: App.Data.TagData[] = [
    { name: 'phishing', color: 'red', scope: 'incident' },
    { name: 'triage', color: null, scope: 'system' },
];
const props = {
    incident: 'INC-0001',
    url: '/api/incidents/INC-0001/events/EVT-001/tags',
    tags,
    canWrite: true,
};

function reply(body: unknown, status = 200) {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

afterEach(() => vi.restoreAllMocks());

describe('TagChips', () => {
    it('colours a coloured Tag and leaves the other neutral', () => {
        const chips = mount(TagChips, { props: { tags } }).findAll('.tag-chip');
        expect(chips[0]?.classes()).toContain('tag-red');
        expect(chips[1]?.classes()).not.toContain('tag-red');
        expect(chips[1]?.attributes('data-colour')).toBe('none');
    });
});

describe('RowTags', () => {
    const coloured = (name: string): App.Data.TagData => ({
        name,
        color: 'teal',
        scope: 'incident',
    });

    it('shows only coloured Tags, two then +N naming the rest', () => {
        const wrapper = mount(RowTags, {
            props: {
                tags: [
                    { name: 'grey', color: null, scope: 'incident' },
                    coloured('a'),
                    coloured('b'),
                    coloured('c'),
                ],
            },
        });
        expect(wrapper.findAll('.tag-chip').map((c) => c.text())).toEqual(['a', 'b']);
        expect(wrapper.find('.more').text()).toBe('+1');
        expect(wrapper.find('.more').attributes('title')).toBe('c');
    });

    it('renders nothing when no Tag is coloured', () => {
        const wrapper = mount(RowTags, {
            props: { tags: [{ name: 'grey', color: null, scope: 'incident' }] },
        });
        expect(wrapper.find('.tag-chip').exists()).toBe(false);
        expect(wrapper.text()).toBe('');
    });
});

describe('TagEditor', () => {
    it('is read-only without write access', () => {
        const wrapper = mount(TagEditor, { props: { ...props, canWrite: false } });
        expect(wrapper.text()).toContain('phishing');
        expect(wrapper.find('input').exists()).toBe(false);
        expect(wrapper.find('button').exists()).toBe(false);
    });

    it('refuses a bad name without calling the API', async () => {
        const fetch = vi.fn();
        vi.stubGlobal('fetch', fetch);
        const wrapper = mount(TagEditor, { props });
        await wrapper.find('[aria-label="Add a Tag"]').trigger('click');
        await wrapper.find('input').setValue('Bad Name');
        await wrapper.find('form').trigger('submit');
        expect(wrapper.text()).toContain('a-z, 0-9, hyphens and colons');
        expect(fetch).not.toHaveBeenCalled();
    });

    it('creates a new Tag with a picked colour and shows the returned list', async () => {
        const next = [...tags, { name: 'c2', color: 'teal', scope: 'incident' }];
        const fetch = vi.fn().mockResolvedValue(reply(next));
        vi.stubGlobal('fetch', fetch);
        const wrapper = mount(TagEditor, { props });
        await wrapper.find('[aria-label="Add a Tag"]').trigger('click');
        await wrapper.find('input').setValue('c2');
        await wrapper.find('[aria-label="teal"]').trigger('click');
        await wrapper.find('form').trigger('submit');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        const [url, init] = fetch.mock.calls[0] as [string, RequestInit];
        expect(url).toBe(props.url);
        expect(JSON.parse(String(init.body))).toEqual({ name: 'c2', color: 'teal' });
        expect(wrapper.text()).toContain('c2');
    });

    it('removes a Tag by name', async () => {
        const fetch = vi.fn().mockResolvedValue(reply([tags[1]]));
        vi.stubGlobal('fetch', fetch);
        const wrapper = mount(TagEditor, { props });
        await wrapper.find('[aria-label="Remove Tag phishing"]').trigger('click');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        const [url, init] = fetch.mock.calls[0] as [string, RequestInit];
        expect(url).toBe(`${props.url}/phishing`);
        expect(init.method).toBe('DELETE');
        expect(wrapper.text()).not.toContain('phishing');
    });
});
