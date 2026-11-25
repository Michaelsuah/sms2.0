import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        // Vite runs in a container and is published on localhost only (compose.dev.yaml).
        origin: 'http://127.0.0.1:5173',
        cors: { origin: 'http://127.0.0.1:8080' },
        hmr: { host: '127.0.0.1' },
        watch: {
            ignored: ['**/storage/framework/views/**', '**/vendor/**', '**/docs/**', '**/planning/**'],
        },
    },
});
