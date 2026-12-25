import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Besley', { weights: [500, 600], styles: ['normal', 'italic'], optimizedFallbacks: false }),
                bunny('Libre Franklin', { weights: [400, 500, 600, 700], optimizedFallbacks: false }),
            ],
        }),
        vue(),
    ],
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});
