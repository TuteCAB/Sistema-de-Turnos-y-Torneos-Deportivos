import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            // Las fuentes se descargan en el build y se sirven desde el propio dominio.
            fonts: [
                bunny('Inter', { alias: 'body', weights: [400, 500, 600, 700] }),
                bunny('Barlow Condensed', { alias: 'heading', weights: [600, 700, 800] }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
