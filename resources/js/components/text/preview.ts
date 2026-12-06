import { ref } from 'vue';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';

export type PreviewState =
    | { status: 'idle' }
    | { status: 'loading' }
    | { status: 'ready'; html: string }
    | { status: 'error'; message: string };

type Render = (text: string) => Promise<string>;

const server: Render = async (text) =>
    (await api.post<App.Data.MarkdownPreviewData>('/api/markdown/preview', { text })).html;

/** Preview state for one field: the latest request wins, so a slow answer never overwrites a newer one. */
export function useMarkdownPreview(render: Render = server) {
    const state = ref<PreviewState>({ status: 'idle' });
    let latest = 0;

    async function load(text: string): Promise<void> {
        const mine = ++latest;
        if (text.trim() === '') {
            state.value = { status: 'ready', html: '' };
            return;
        }
        state.value = { status: 'loading' };
        try {
            const html = await render(text);
            if (mine === latest) {
                state.value = { status: 'ready', html };
            }
        } catch (error) {
            if (mine === latest) {
                state.value = { status: 'error', message: errorMessage(error) };
            }
        }
    }

    return { state, load };
}
