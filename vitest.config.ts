import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

// Vitest covers pure TypeScript modules only (COMMON-STANDARD §2, §10).
export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    test: {
        include: ['tests/js/**/*.test.ts'],
        environment: 'node',
    },
});
