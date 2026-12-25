import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/*.vue', { eager: true });

createInertiaApp({
    title: (title) => `${title} | Sealed Orders`,
    resolve: (name) => pages[`./pages/${name}.vue`],
});
