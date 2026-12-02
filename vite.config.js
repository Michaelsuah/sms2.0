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
        // Both loopback spellings of the app (localhost / 127.0.0.1, any port): a page opened as localhost:8080 could
        // otherwise not load its module scripts (CORS). Sign-in no longer depends on them (x-alt.device-script).
        cors: { origin: /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/ },
        hmr: { host: '127.0.0.1' },
        watch: {
            ignored: ['**/storage/framework/views/**', '**/vendor/**', '**/docs/**', '**/planning/**'],
        },
    },
});
