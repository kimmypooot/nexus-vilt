import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import DialogHost from '@cscro8/ui/Components/Feedback/DialogHost.vue';

const appName = import.meta.env.VITE_APP_NAME || 'FO Nexus';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    progress: { color: 'var(--color-accent)', delay: 100 },
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => [h(App, props), h(DialogHost)] })
            .use(plugin)
            .mount(el);
    },
});
