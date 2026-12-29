import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/admin.css',
                'resources/js/app.js',
                'resources/js/checkout.js',
                'resources/js/f08-home.js',
                'resources/js/f05.js',
                'resources/js/order-tracking.js',
                'resources/js/admin.js',
                'resources/js/theme-init.js',
                'resources/images/bw-logo.webp',
            ],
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
