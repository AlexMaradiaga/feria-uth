import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import JavaScriptObfuscator from 'javascript-obfuscator';

const obfuscatePages = {
    name: 'obfuscate-fair-frontend',
    apply: 'build',
    enforce: 'post',
    renderChunk(code, chunk) {
        const fullFrontend = process.env.FERIA_OBFUSCATE_FRONTEND === '1';
        const entry = chunk.facadeModuleId?.replaceAll('\\', '/');
        if (!fullFrontend && !entry?.includes('/resources/js/Pages/')) return null;
        const hasApplicationCode = Object.keys(chunk.modules).some(id => id.replaceAll('\\', '/').includes('/resources/js/'));
        if (!hasApplicationCode) return null;

        return {
            code: JavaScriptObfuscator.obfuscate(code, {
                compact: true,
                target: 'browser-no-eval',
                identifierNamesGenerator: 'hexadecimal',
                ignoreImports: true,
                stringArrayEncoding: fullFrontend ? ['base64'] : [],
                stringArrayThreshold: fullFrontend ? 1 : 0.35,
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

