import { beforeEach, describe, expect, it, vi } from 'vitest';

const ctor = vi.hoisted(() => vi.fn());
vi.mock('laravel-echo', () => ({
    default: class {
        constructor(options: unknown) {
            ctor(options);
        }
    },
}));
vi.mock('pusher-js', () => ({ default: class {} }));

import { echo, resetEcho } from './echo';

const settings = { key: 'pub-key', host: 'ws.example.test', port: 8443, scheme: 'https' };

describe('echo', () => {
    beforeEach(() => {
        resetEcho();
        ctor.mockClear();
    });

    it('is null when the server shares no Reverb settings', () => {
        expect(echo(null)).toBeNull();
        expect(ctor).not.toHaveBeenCalled();
    });

    it('connects to the shared host, port and key over TLS for https', () => {
        expect(echo(settings)).not.toBeNull();
        expect(ctor).toHaveBeenCalledWith(
            expect.objectContaining({
                broadcaster: 'reverb',
                key: 'pub-key',
                wsHost: 'ws.example.test',
                wsPort: 8443,
                wssPort: 8443,
                forceTLS: true,
            }),
        );
    });

    it('does not force TLS for http and reuses one client', () => {
        const first = echo({ ...settings, scheme: 'http', port: 8081 });
        expect(echo(null)).toBe(first);
        expect(ctor).toHaveBeenCalledTimes(1);
        expect(ctor).toHaveBeenCalledWith(
            expect.objectContaining({ forceTLS: false, wsPort: 8081 }),
        );
    });
});
