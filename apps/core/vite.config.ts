import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite-plus';

const js = new URL('./resources/js/', import.meta.url);
const source = (name: string) => fileURLToPath(new URL(name, js));

export default defineConfig({
    plugins: [tailwindcss()],
    resolve: {
        alias: { '@': fileURLToPath(js) },
    },
    build: {
        lib: {
            entry: {
                workspace: source('pages/workspace.tsx'),
                'app-launcher': source('pages/app-launcher.tsx'),
                inbox: source('pages/inbox.tsx'),
                'notification-preferences': source('pages/notification-preferences.tsx'),
                ui: source('public-ui.ts'),
            },
            formats: ['es'],
        },
        rollupOptions: {
            external: [/^react(?:-dom)?(?:\/|$)/, /^@inertiajs\//],
        },
    },
});
