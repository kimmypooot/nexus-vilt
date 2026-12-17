import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.js'], refresh: true }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
    ],
    resolve: {
        // The shared kit (@cscro8/ui, linked from ../csc-ui) carries no Vue of its own.
        dedupe: ['vue', '@inertiajs/vue3'],
    },
    server: { fs: { allow: ['.', '../csc-ui'] } },
});
