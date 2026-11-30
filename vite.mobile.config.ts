import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'
import { defineConfig, loadEnv } from 'vite'
import { pdfjsStandardFonts } from './vite.pdfjs'

/**
 * Standalone build of the app for Capacitor (Android/iOS): `npm run build:mobile`.
 * Output: dist-mobile/ (Capacitor's webDir). VITE_API_URL must point to the server,
 * e.g. VITE_API_URL=https://taalim.innoblast.net npm run build:mobile
 */
export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), 'VITE_')
    if (!env.VITE_API_URL) {
        throw new Error('Set VITE_API_URL (the server address) for the mobile build.')
    }

    return {
        root: fileURLToPath(new URL('./resources/app', import.meta.url)),
        base: './',
        envDir: process.cwd(),
        plugins: [react(), tailwindcss(), pdfjsStandardFonts()],
        resolve: { alias: { '@': fileURLToPath(new URL('./resources/app', import.meta.url)) } },
        define: { 'import.meta.env.VITE_AUTH_MODE': JSON.stringify('token'), 'import.meta.env.VITE_MOBILE': JSON.stringify('1') },
        build: { outDir: fileURLToPath(new URL('./dist-mobile', import.meta.url)), emptyOutDir: true },
    }
})
