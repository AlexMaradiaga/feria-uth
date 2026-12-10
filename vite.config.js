import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import JavaScriptObfuscator from 'javascript-obfuscator';

const obfuscatePages = {
    name: 'obfuscate-fair-pages',
    apply: 'build',
    enforce: 'post',
    renderChunk(code, chunk) {
        const entry = chunk.facadeModuleId?.replaceAll('\\', '/');
        if (!entry?.includes('/resources/js/Pages/')) return null;

        return {
            code: JavaScriptObfuscator.obfuscate(code, {
                compact: true,
                target: 'browser-no-eval',
                identifierNamesGenerator: 'hexadecimal',
                ignoreImports: true,
                stringArrayThreshold: 0.35,
                stringArrayCallsTransform: false,
                seed: 2026,
            }).getObfuscatedCode(),
            map: null,
        };
    },
};

export default defineConfig({
    plugins: [laravel({ input: ['resources/js/app.js'], refresh: true }), vue(), tailwindcss(), obfuscatePages],
    build: { sourcemap: false },
});

