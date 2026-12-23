import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    esbuild: { jsx: 'automatic' },
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
    test: {
        environment: 'jsdom',
        setupFiles: ['resources/js/__tests__/setup.ts'],
        include: ['resources/js/**/*.test.{ts,tsx}'],
        coverage: {
            provider: 'v8',
            include: ['resources/js/**/*.{ts,tsx}'],
            // Generated shadcn/ui components, type declarations and the entry points that only start the app.
            exclude: ['resources/js/components/ui/**', 'resources/js/types/**', 'resources/js/app.tsx', 'resources/js/ssr.tsx', 'resources/js/__tests__/**'],
            reporter: ['text-summary'],
            thresholds: { lines: 60, branches: 50 },
        },
    },
});
