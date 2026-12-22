import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/docx-viewer.js', 'resources/css/filament/admin/theme.css'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        host: '127.0.0.1',
        port: 5180,
        strictPort: true,
        origin: 'http://hrms-php-laravel-filament.test:5180',
        allowedHosts: ['hrms-php-laravel-filament.test'],
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
