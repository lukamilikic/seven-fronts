import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { click, sound } from './sound.ts';

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/*.vue', { eager: true });

createInertiaApp({
    title: (title) => `${title} | Seven Fronts`,
    resolve: (name) => pages[`./pages/${name}.vue`],
});

// One listener for every button in the game, and every link drawn as one. A sound that cannot play must never get in the way.
document.addEventListener('click', (e) => {
    if (sound.value && (e.target as Element).closest('button, .button')) click().catch(() => {});
}, true);
