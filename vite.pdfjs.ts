import { cpSync } from 'node:fs'
import { join } from 'node:path'
import type { Plugin } from 'vite'

/**
 * Copies pdf.js's standard fonts next to the build (build/pdfjs/standard_fonts), for PDFs that
 * don't embed Helvetica and the like, such as the stamp PdfStamper adds. Used by the in-app
 * viewer of "view only" PDFs (resources/app/pages/learn/PdfViewer.tsx).
 */
export function pdfjsStandardFonts(): Plugin {
    return {
        name: 'pdfjs-standard-fonts',
        apply: 'build',
        writeBundle(options) {
            if (options.dir) {
                cpSync('node_modules/pdfjs-dist/standard_fonts', join(options.dir, 'pdfjs/standard_fonts'), { recursive: true })
            }
        },
    }
}
