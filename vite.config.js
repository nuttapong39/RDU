import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // login-scene.js: the login page's Three.js scene; drug-code-sets.js: the settings page editor; setup-code.js: the wizard's first page — each loaded on its own page only
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/login-scene.js', 'resources/js/drug-code-sets.js', 'resources/js/setup-code.js'],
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
