import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { loadEnv } from 'vite';
import { defineConfig } from 'vitest/config';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, '.', '');
    const devOrigin = env.VITE_DEV_ORIGIN;
    return {
        plugins: [
            // laravel-vite-plugin refuses to start a dev server when CI is set, and Vitest runs one.
            ...(mode === 'test'
                ? []
                : [
                      laravel({
                          input: ['resources/js/app.ts', 'resources/css/standalone.css'],
                          refresh: true,
                      }),
                  ]),
            vue({
                template: {
                    transformAssetUrls: { base: null, includeAbsolute: false },
                    // Vue's tag list predates <search>, so it would resolve it to any `search` binding instead.
                    compilerOptions: { isCustomElement: (tag) => tag === 'search' },
                },
            }),
        ],
        resolve: { alias: { '@': '/resources/js' } },
        server: {
            watch: { ignored: ['**/storage/framework/**'] },
            // In the dev stack Vite runs in a container: listen on every interface and tell browsers the published address.
            // laravel-vite-plugin allows only `origin` for CORS once it is set, so the app's own origin is named too.
            ...(devOrigin
                ? {
                      host: true,
                      strictPort: true,
                      origin: devOrigin,
                      cors: { origin: [devOrigin, ...(env.APP_URL ? [env.APP_URL] : [])] },
                  }
                : {}),
        },
        test: {
            environment: 'jsdom',
            include: ['resources/js/**/*.test.ts'],
        },
    };
});
