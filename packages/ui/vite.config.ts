import { defineConfig } from 'vite-plus';
export default defineConfig({
    lint: {
        ignorePatterns: ['node_modules/**'],
        options: { denyWarnings: true, typeAware: true },
    },
    fmt: { tabWidth: 4, singleQuote: true, semi: true, printWidth: 80 },
});
