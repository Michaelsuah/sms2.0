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
        // Both names of the local app: a page opened at localhost:8080 must also load the module scripts (device ID,
        // Prompt 06), or sign-in reports "did not send its device details".
        cors: { origin: ['http://127.0.0.1:8080', 'http://localhost:8080'] },
        hmr: { host: '127.0.0.1' },
        watch: {
            ignored: ['**/storage/framework/views/**', '**/vendor/**', '**/docs/**', '**/planning/**'],
        },
    },
});
