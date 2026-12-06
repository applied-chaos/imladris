import { describe, expect, it } from 'vitest';
import { useMarkdownPreview } from './preview';

describe('useMarkdownPreview', () => {
    it('loads then shows the html', async () => {
        const { state, load } = useMarkdownPreview(async (t) => `<p>${t}</p>`);
        const pending = load('hi');
        expect(state.value.status).toBe('loading');
        await pending;
        expect(state.value).toEqual({ status: 'ready', html: '<p>hi</p>' });
    });

    it('skips the server for blank text', async () => {
        const { state, load } = useMarkdownPreview(async () => {
            throw new Error('no call');
        });
        await load('  \n');
        expect(state.value).toEqual({ status: 'ready', html: '' });
    });

    it('reports a failure and recovers on the next try', async () => {
        let fail = true;
        const { state, load } = useMarkdownPreview(async () => {
            if (fail) {
                throw new Error('Offline');
            }
            return '<p>ok</p>';
        });
        await load('x');
        expect(state.value).toEqual({ status: 'error', message: 'Offline' });
        fail = false;
        await load('x');
        expect(state.value.status).toBe('ready');
    });

    it('ignores a slow answer that a newer request replaced', async () => {
        const resolvers: ((html: string) => void)[] = [];
        const { state, load } = useMarkdownPreview(
            () => new Promise<string>((resolve) => resolvers.push(resolve)),
        );
        const first = load('a');
        const second = load('b');
        resolvers[1]?.('<p>b</p>');
        await second;
        resolvers[0]?.('<p>a</p>');
        await first;
        expect(state.value).toEqual({ status: 'ready', html: '<p>b</p>' });
    });
});
