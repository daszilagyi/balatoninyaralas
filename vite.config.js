import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // Látogatói JS csak az interaktív blokkokat (kvíz, űrlap) tartalmazó landingeken;
            // html-landing.js: a saját HTML-es landing keretének hídja.
            input: ['resources/css/app.css', 'resources/js/landing.js', 'resources/js/html-landing.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
