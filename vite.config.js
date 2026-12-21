import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { copyFileSync, mkdirSync } from 'node:fs';

// Chart.js and SweetAlert2 are plain scripts the KPI page's inline code calls as globals (Chart, Swal), so they are
// copied as they are to public/vendor — served by the app itself, not a CDN, so the page works with no internet.
// The copy is not committed; every build and every `npm run dev` makes it.
const vendorScripts = () => ({
    name: 'rdu-vendor-scripts',
    // buildStart, not closeBundle: it also runs when `npm run dev` starts, where no bundle is ever closed.
    buildStart() {
        mkdirSync('public/vendor', { recursive: true });
        copyFileSync('node_modules/chart.js/dist/chart.umd.js', 'public/vendor/chart.umd.js');
        copyFileSync('node_modules/sweetalert2/dist/sweetalert2.all.min.js', 'public/vendor/sweetalert2.all.min.js');
    },
});

export default defineConfig({
    plugins: [
        laravel({
            // login-scene.js: the login page's Three.js scene; drug-code-sets.js: the settings page editor; setup-code.js: the wizard's first page — each loaded on its own page only; fonts.css: the default fonts
            input: ['resources/css/app.css', 'resources/css/fonts.css', 'resources/js/app.js', 'resources/js/login-scene.js', 'resources/js/drug-code-sets.js', 'resources/js/setup-code.js'],
            refresh: true,
        }),
        tailwindcss(),
        vendorScripts(),
    ],
    experimental: {
        // Fonts and images named inside a CSS file are written relative to that file, not as "/build/assets/…": the app
        // may live in a sub-folder (the dev and UAT copy is /RDU/public/), where a root-relative URL is a 404.
        renderBuiltUrl: (filename, { hostType }) => (hostType === 'css' ? { relative: true } : undefined),
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
