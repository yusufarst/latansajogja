import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/direct.ts'],
            refresh: ['resources/views/**', 'resources/jogja/**', 'public/jogja/**'],
        }),
        wayfinder({ formVariants: true }),
    ],
    server: {
        watch: {
            ignored: ['**/.claude/**', '**/vendor/**'],
        },
    },
});
