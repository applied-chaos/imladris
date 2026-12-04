import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import '../css/imladris.css';
import '../css/app.css';
import { initTheme } from './lib/theme';
import { appTitle } from './lib/title';

const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue', { eager: true });

initTheme();

createInertiaApp({
    title: appTitle,
    resolve: (name) => {
        const page = pages[`./pages/${name}.vue`];
        if (page === undefined) {
            throw new Error(`Unknown Inertia page: ${name}`);
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});
