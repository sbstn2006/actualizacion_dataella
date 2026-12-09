//

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import DataellaShell from './Components/DataellaShell.vue';

const pages = import.meta.glob('./Pages/**/*.vue', {
    eager: true,
});

createInertiaApp({
    title: (title) => `${title} - Dataella`,

    resolve: (name) => {
        const page = pages[`./Pages/${name}.vue`];

        if ((name.startsWith('Admin/') && name !== 'Admin/Categories/Print')
            || name.startsWith('Presupuestos/')
            || name.startsWith('Catalogo/')) {
            page.default.layout ??= DataellaShell;
        }

        return page;
    },

    setup({ el, App, props, plugin }) {
        createApp({
            render: () => h(App, props),
        })
            .use(plugin)
            .mount(el);
    },
});
