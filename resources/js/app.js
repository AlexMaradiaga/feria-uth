import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { installPrivateResponses } from './privateResponses';

const pages = import.meta.glob('./Pages/*.vue');

installPrivateResponses().then(page => createInertiaApp({
    page,
    progress: { includeCSS: false },
    resolve: (name) => pages[`./Pages/${name}.vue`](),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
})).catch(error => {
    document.getElementById('app').textContent = 'No se pudo cargar la aplicación. Recargá la página.';
    console.error(error);
});

if (import.meta.env.PROD && window.isSecureContext && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/service-worker.js').catch(error => {
            console.warn('No se pudo registrar la aplicación instalable.', error);
        });
    });
}

