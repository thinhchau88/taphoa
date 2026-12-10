import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Two independent bundles: the customer website and the back office.
// (A POS bundle is added with the POS phase.)
export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/storefront/app.css',
                'resources/js/storefront/app.js',
                'resources/css/admin/app.css',
                'resources/js/admin/app.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
