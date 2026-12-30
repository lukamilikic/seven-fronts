import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { play } from './sound.ts';

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/*.vue');

createInertiaApp({
    title: (title) => `${title} | Seven Fronts`,
    resolve: async (name) => (await pages[`./pages/${name}.vue`]()).default,
});

// Keys for whatever is written down: an order chosen from a menu, a message or a form sent.
document.addEventListener('change', (e) => { if ((e.target as Element).matches('select.pick')) play('key'); }, true);
document.addEventListener('submit', (e) => { if (!(e.target as Element).matches('[data-seal]')) play('key'); }, true);
