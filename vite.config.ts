import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import laravel from 'laravel-vite-plugin'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'
import { pdfjsStandardFonts } from './vite.pdfjs'

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/app/main.tsx', 'resources/css/public.css', 'resources/css/filament/admin/theme.css', 'resources/css/fonts/plex.css'],
            refresh: ['resources/views/**'],
        }),
        react(),
        tailwindcss(),
        pdfjsStandardFonts(),
    ],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/app', import.meta.url)) },
    },
    server: {
        host: 'localhost',
        port: 5173,
        strictPort: true,
        watch: { ignored: ['**/storage/framework/views/**', '**/vendor/**'] },
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks: (id) => {
                    if (id.includes('node_modules/react') || id.includes('node_modules/scheduler')) return 'react'
                    if (id.includes('node_modules/@radix-ui')) return 'radix'
                    if (id.includes('node_modules/i18next') || id.includes('node_modules/react-i18next')) return 'i18n'
                },
            },
        },
    },
})
