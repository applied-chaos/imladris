import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vitest/config';

export default defineConfig(({ mode }) => ({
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
            template: { transformAssetUrls: { base: null, includeAbsolute: false } },
        }),
    ],
    resolve: { alias: { '@': '/resources/js' } },
    server: { watch: { ignored: ['**/storage/framework/**'] } },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.ts'],
    },
}));
