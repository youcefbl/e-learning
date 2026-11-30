import { useQuery } from '@tanstack/react-query'
import { ArrowLeft } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { ApiError, get, shouldRetry } from '@/lib/api'

interface LessonPdf {
  url: string
  name: string
  view_only: boolean
}

/**
 * A lesson PDF the teacher marked "view only" (security plan S3): read in the app, page by
 * page, with no download or print button. The file is the student's own stamped copy, so a
 * screenshot still carries their email and reference code. pdf.js loads only on this screen.
 */
export default function PdfViewer() {
  const { t } = useTranslation()
  const { lessonId } = useParams()
  const box = useRef<HTMLDivElement>(null)
  const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading')
  const [pages, setPages] = useState(0)

  // A fresh 2-minute link each time the screen opens; never kept in the cache.
  const doc = useQuery({
    queryKey: ['lesson-pdf', lessonId],
    queryFn: () => get<LessonPdf>(`/lessons/${lessonId}/pdf`),
    gcTime: 0,
    staleTime: Infinity,
    retry: shouldRetry,
  })

  useEffect(() => {
    const el = box.current
    const url = doc.data?.url
    if (!el || !url) return
    let cancelled = false
    let destroy: (() => void) | undefined
    setState('loading')

    void (async () => {
      try {
        // The "legacy" build: the modern one needs browser features older Android phones lack.
        const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs')
        pdfjs.GlobalWorkerOptions.workerSrc = (await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')).default
        // Fonts for PDFs that don't embed them (copied next to the build, see vite.pdfjs.ts).
        const standardFontDataUrl = import.meta.env.DEV
          ? new URL('/node_modules/pdfjs-dist/standard_fonts/', import.meta.url).href
          : new URL('../pdfjs/standard_fonts/', import.meta.url).href
        // Bundled fonts rather than the system's: a missing Helvetica falls back to a font with other widths.
        const task = pdfjs.getDocument({ url, standardFontDataUrl, useSystemFonts: false })
        destroy = () => void task.destroy()
        const pdf = await task.promise
        if (cancelled) return
        el.replaceChildren()
        setPages(pdf.numPages)
        setState('ready')
        const ratio = window.devicePixelRatio || 1
        for (let n = 1; n <= pdf.numPages && !cancelled; n++) {
          const page = await pdf.getPage(n)
          const base = page.getViewport({ scale: 1 })
          const viewport = page.getViewport({ scale: (el.clientWidth / base.width) * ratio })
          const canvas = document.createElement('canvas')
          canvas.width = viewport.width
          canvas.height = viewport.height
          canvas.className = 'w-full rounded-md border bg-white shadow-sm'
          canvas.setAttribute('aria-label', t('learn.pdf_page', { n, total: pdf.numPages }))
          canvas.setAttribute('role', 'img')
          el.appendChild(canvas)
          await page.render({ canvas, viewport }).promise
        }
      } catch {
        if (!cancelled) setState('error')
      }
    })()

    return () => {
      cancelled = true
      destroy?.()
    }
  }, [doc.data?.url, t])

  if (doc.isPending) return <ListSkeleton rows={4} />
  if (doc.isError)
    return <ErrorState message={doc.error instanceof ApiError ? doc.error.message : undefined} onRetry={() => doc.refetch()} />

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4 pb-24">
      <Link to={`/lessons/${lessonId}`} className="inline-flex min-h-11 w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('learn.back_to_lesson')}
      </Link>
      <h1 className="text-xl font-semibold">
        <bdi>{doc.data.name}</bdi>
      </h1>
      <p className="text-sm text-muted-foreground">{t('learn.view_only_note')}</p>
      {state === 'loading' && <ListSkeleton rows={3} />}
      {state === 'error' && <ErrorState onRetry={() => doc.refetch()} />}
      {state === 'ready' && pages > 0 && <p className="sr-only">{t('learn.pdf_pages', { count: pages })}</p>}
      {/* Left-to-right: canvases inherit the text direction, and pdf.js places each glyph assuming LTR. */}
      <div ref={box} dir="ltr" className="flex select-none flex-col gap-4" onContextMenu={(e) => e.preventDefault()} />
    </div>
  )
}
