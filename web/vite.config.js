import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [bunny('Alegreya Sans', { weights: [400, 500, 700], styles: ['normal', 'italic'], optimizedFallbacks: false })],
        }),
        vue(),
    ],
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});
