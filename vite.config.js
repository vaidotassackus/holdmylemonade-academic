// vite.config.js
import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import path from 'path'

const buildOutDir = process.env.VITE_BUILD_OUT_DIR || 'public/build'

export default defineConfig({
    define: {
        // Vue I18n 10+ always uses the JIT compiler, which evaluates message ASTs
        // without `new Function`, so the production app can keep a strict CSP
        // without `unsafe-eval`. Locale JSON is compiled at runtime, so keep the compiler.
        __INTLIFY_DROP_MESSAGE_COMPILER__: false,
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        vue({
            template: {
                compilerOptions: {
                    isCustomElement: (tag) => tag === 'stripe-pricing-table',
                },
            },
        }),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },
    build: {
        outDir: buildOutDir,
        cssCodeSplit: true,
        rollupOptions: {
            output: {
                manualChunks: {
                    // Vue core
                    'vue-vendor': ['vue', '@vue/runtime-dom', '@vue/runtime-core', '@vue/reactivity'],
                    // Inertia
                    'inertia': ['@inertiajs/vue3'],
                    // Lottie (heavy, lazy load)
                    'lottie': ['lottie-web/build/player/lottie_light'],
                    // i18n
                    'i18n': ['vue-i18n'],
                },
            },
        },
    },
    server: {
        host: '127.0.0.1',   // ne [::1]
        port: 5173,
        strictPort: true,
        hmr: {
            host: '127.0.0.1',
            port: 5173,
        },
    },
})
