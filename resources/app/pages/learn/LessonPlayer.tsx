import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, CheckCircle2, Download, FileText, ListTree, Lock, Maximize, Minimize, PlayCircle } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import { ProgressBar } from '@/components/common/Progress'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet'
import { ApiError, get, put } from '@/lib/api'
import { formatBytes, formatDuration } from '@/lib/format'
import type { LessonView, Outline } from '@/lib/types'
import { cn } from '@/lib/utils'
import { download, openExternalAfter } from '@/native/external'
import { onResume } from '@/native/lifecycle'
import NotFound from '@/pages/NotFound'

function Curriculum({ outline, current, onNavigate }: { outline: Outline; current: number; onNavigate?: () => void }) {
  const { t } = useTranslation()
  return (
    <nav aria-label={t('course.syllabus')} className="flex flex-col gap-4">
      {outline.enrollment && <ProgressBar value={outline.enrollment.progress_percent} label={t('learn.course_progress')} />}
      <ol className="flex flex-col gap-4">
        {outline.modules.map((m) => (
          <li key={m.id}>
            <h3 className="mb-1 px-2 text-sm font-semibold text-muted-foreground"><bdi>{m.title}</bdi></h3>
            <ul>
              {m.lessons.map((l) => {
                const Icon = l.completed ? CheckCircle2 : l.locked ? Lock : l.has_video ? PlayCircle : FileText
                const active = l.id === current
                const inner = (
                  <>
                    <Icon aria-hidden className={cn('size-4 shrink-0', l.completed ? 'text-success' : 'text-muted-foreground')} />
                    <span className="flex-1"><bdi>{l.title}</bdi></span>
                    {l.completed && <span className="sr-only">{t('learn.completed')}</span>}
                  </>
                )
                return (
                  <li key={l.id}>
                    {l.locked ? (
                      <div className="flex min-h-11 items-center gap-2 rounded-md px-2 text-sm text-muted-foreground">{inner}</div>
                    ) : (
                      <Link
                        to={`/lessons/${l.id}`}
                        onClick={onNavigate}
                        aria-current={active ? 'page' : undefined}
                        className={cn('flex min-h-11 items-center gap-2 rounded-md px-2 text-sm hover:bg-accent', active && 'bg-primary-soft font-medium text-primary hover:bg-primary-soft')}
                      >
                        {inner}
                      </Link>
                    )}
                  </li>
                )
              })}
            </ul>
          </li>
        ))}
      </ol>
    </nav>
  )
}

/**
 * Spots the watermark moves between, as percentages of the player. Kept away from the top
 * corners (fullscreen button) and the bottom band (the browser's controls).
 */
const MARK_SPOTS = [
  { top: '40%', left: '30%' },
  { top: '62%', left: '52%' },
  { top: '22%', left: '12%' },
  { top: '58%', left: '8%' },
  { top: '26%', left: '48%' },
]

/**
 * Security plan S2: no download button or picture-in-picture, a moving watermark with the
 * student's name and reference (so a screen recording names its account), and our own
 * fullscreen so the watermark stays on screen. The signed link lasts 10 minutes: when it
 * stops working, the lesson is fetched again and playback continues where it was.
 */
function VideoPlayer({
  lesson,
  onProgress,
  onEnded,
  onExpired,
}: {
  lesson: LessonView
  onProgress: (s: number) => void
  onEnded: () => void
  onExpired: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const ref = useRef<HTMLVideoElement>(null)
  const box = useRef<HTMLDivElement>(null)
  const lastSent = useRef(0)
  const resumeAt = useRef<{ time: number; playing: boolean } | null>(null)
  const [spot, setSpot] = useState(0)
  const [fullscreen, setFullscreen] = useState(false)
  const url = lesson.video!.url

  useEffect(() => {
    const v = ref.current
    if (!v) return
    const send = () => {
      const s = Math.floor(v.currentTime)
      if (Math.abs(s - lastSent.current) >= 5) {
        lastSent.current = s
        onProgress(s)
      }
    }
    const tick = window.setInterval(() => !v.paused && send(), 15_000)
    v.addEventListener('pause', send)
    return () => {
      window.clearInterval(tick)
      v.removeEventListener('pause', send)
      send()
    }
  }, [lesson.id, onProgress])

  // A new link (after expiry): swap it in and continue from the same second.
  useEffect(() => {
    const v = ref.current
    if (!v || v.getAttribute('src') === url) return
    const at = resumeAt.current ?? (v.currentTime > 0 ? { time: v.currentTime, playing: !v.paused } : null)
    v.setAttribute('src', url)
    v.load()
    if (at) {
      v.addEventListener('loadedmetadata', () => {
        v.currentTime = at.time
        if (at.playing) void v.play().catch(() => {})
      }, { once: true })
    }
    resumeAt.current = null
  }, [url])

  useEffect(() => {
    const move = window.setInterval(() => setSpot((s) => (s + 1) % MARK_SPOTS.length), 20_000)
    const onChange = () => setFullscreen(document.fullscreenElement === box.current)
    document.addEventListener('fullscreenchange', onChange)
    return () => {
      window.clearInterval(move)
      document.removeEventListener('fullscreenchange', onChange)
    }
  }, [])

  const toggleFullscreen = () => {
    const el = box.current
    const v = ref.current as (HTMLVideoElement & { webkitEnterFullscreen?: () => void }) | null
    if (document.fullscreenElement) void document.exitFullscreen()
    else if (el?.requestFullscreen) void el.requestFullscreen().catch(() => v?.webkitEnterFullscreen?.())
    else v?.webkitEnterFullscreen?.() // iPhone: only the system player can go fullscreen
  }

  return (
    <div
      ref={box}
      className="relative overflow-hidden rounded-lg bg-foreground [&:fullscreen]:flex [&:fullscreen]:items-center [&:fullscreen]:rounded-none"
      onContextMenu={(e) => e.preventDefault()}
    >
      <video
        ref={ref}
        key={lesson.id}
        src={url}
        controls
        controlsList="nodownload nofullscreen noremoteplayback"
        disablePictureInPicture
        playsInline
        preload="metadata"
        className={cn('aspect-video w-full', fullscreen && 'h-full')}
        aria-label={lesson.title}
        onLoadedMetadata={(e) => {
          if (resumeAt.current) return
          const pos = lesson.progress.position_seconds
          if (pos > 5 && pos < e.currentTarget.duration - 5 && e.currentTarget.currentTime < 1) e.currentTarget.currentTime = pos
        }}
        onError={(e) => {
          // Usually the 10-minute link expired: get a fresh one.
          const v = e.currentTarget
          resumeAt.current = { time: v.currentTime, playing: !v.paused || v.currentTime > 0 }
          void onExpired()
        }}
        onEnded={onEnded}
      >
        {t('learn.video_unsupported')}
      </video>
      {lesson.watermark && (
        <span
          aria-hidden
          className="pointer-events-none absolute select-none whitespace-nowrap text-xs font-medium text-white/45 transition-all duration-[2000ms] [text-shadow:0_1px_2px_rgb(0_0_0/0.6)] sm:text-sm"
          style={MARK_SPOTS[spot]}
        >
          <bdi>{lesson.watermark}</bdi>
        </span>
      )}
      <Button
        type="button"
        variant="ghost"
        size="icon"
        onClick={toggleFullscreen}
        aria-label={fullscreen ? t('learn.exit_fullscreen') : t('learn.fullscreen')}
        className="absolute end-2 top-2 bg-black/40 text-white hover:bg-black/60 hover:text-white"
      >
        {fullscreen ? <Minimize aria-hidden /> : <Maximize aria-hidden />}
      </Button>
    </div>
  )
}

export default function LessonPlayer() {
  const { t } = useTranslation()
  const { lessonId } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [sheet, setSheet] = useState(false)

  const lesson = useQuery({ queryKey: ['lesson', lessonId], queryFn: () => get<LessonView>(`/lessons/${lessonId}`), staleTime: 60_000 })
  const slug = lesson.data?.course.slug
  const outline = useQuery({ queryKey: ['outline', slug], queryFn: () => get<Outline>(`/courses/${slug}/outline`), enabled: !!slug })

  // Signed video links expire; refresh the lesson when the app comes back after a while.
  const refetchLesson = lesson.refetch
  useEffect(() => onResume(() => void refetchLesson()), [refetchLesson])

  const save = useMutation({
    mutationFn: (body: { position_seconds?: number; completed?: boolean }) => put<{ completed: boolean; course_progress: number | null }>(`/lessons/${lessonId}/progress`, body),
    onSuccess: (res, body) => {
      if (body.completed) {
        void qc.invalidateQueries({ queryKey: ['outline', slug] })
        void qc.invalidateQueries({ queryKey: ['home'] })
        qc.setQueryData<LessonView>(['lesson', lessonId], (l) => (l ? { ...l, progress: { ...l.progress, completed: true } } : l))
        if (res.course_progress === 100) toast.success(t('learn.course_done'))
      }
    },
    onError: (_e, body) => body.completed && toast.error(t('learn.progress_failed')),
  })
  const saveRef = useRef(save.mutate)
  saveRef.current = save.mutate

  if (lesson.isPending) return <ListSkeleton rows={4} />
  if (lesson.error instanceof ApiError && lesson.error.status === 404) return <NotFound />
  // Too many lessons in a short time, or the school paused this account's lessons: the server says why.
  if (lesson.error instanceof ApiError && ['content_limit', 'content_frozen'].includes(lesson.error.code)) return <ErrorState message={lesson.error.message} />
  if (lesson.error instanceof ApiError && lesson.error.status === 403)
    return (
      <ErrorState message={t(`learn.reason.${['subscription_required', 'subscription_expired', 'not_enrolled'].includes(lesson.error.code) ? lesson.error.code : 'subscription_required'}`)} />
    )
  if (lesson.isError) return <ErrorState onRetry={() => lesson.refetch()} />

  const l = lesson.data
  const done = l.progress.completed
  const completeAndNext = () => {
    if (!done) save.mutate({ completed: true })
    if (l.next_id) navigate(`/lessons/${l.next_id}`)
  }

  return (
    <div className="grid grid-cols-1 gap-8 pb-24 lg:grid-cols-[minmax(0,1fr)_20rem] lg:pb-0">
      <article className="flex min-w-0 flex-col gap-6" lang={l.course.language} dir={l.course.language === 'ar' ? 'rtl' : 'ltr'}>
        <header className="flex flex-col gap-2">
          <Link to={`/courses/${l.course.slug}`} className="inline-flex min-h-11 w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
            <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
            <bdi>{l.course.title}</bdi>
          </Link>
          <p className="text-sm text-muted-foreground">
            <bdi>{l.module.title}</bdi>
            {l.position.index && ` · ${t('learn.lesson_of', { n: l.position.index, total: l.position.total })}`}
          </p>
          <h1 className="text-2xl font-semibold"><bdi>{l.title}</bdi></h1>
        </header>

        {l.video && (
          <VideoPlayer
            lesson={l}
            onProgress={(s) => saveRef.current({ position_seconds: s })}
            onEnded={() => saveRef.current({ completed: true })}
            onExpired={() => lesson.refetch()}
          />
        )}

        {l.body && <div className="prose-lesson" dangerouslySetInnerHTML={{ __html: l.body }} />}

        {l.transcript && (
          <details className="rounded-lg border bg-card">
            <summary className="flex min-h-12 cursor-pointer items-center px-4 font-medium">{t('learn.transcript')}</summary>
            <p className="whitespace-pre-line border-t px-4 py-3">{l.transcript}</p>
          </details>
        )}

        {(l.pdf || l.resources.length > 0) && (
          <section aria-labelledby="h-files" className="rounded-lg border bg-card p-4">
            <h2 id="h-files" className="mb-2 font-semibold">
              {t('learn.files')}
            </h2>
            <ul className="divide-y">
              {l.pdf && (
                <li className="flex items-center gap-3 py-2">
                  <FileText aria-hidden className="size-5 text-muted-foreground" />
                  <span className="flex-1 truncate"><bdi>{l.pdf.name}</bdi></span>
                  {l.pdf.view_only ? (
                    // The teacher chose "view only": read in the app, no download button.
                    <Button variant="outline" asChild>
                      <Link to={`/lessons/${l.id}/document`}>{t('learn.open')}</Link>
                    </Button>
                  ) : (
                    <Button
                      variant="outline"
                      onClick={() =>
                        // The student's own stamped copy, made on first open (can take a few seconds).
                        openExternalAfter(async () => (await get<{ url: string }>(`/lessons/${l.id}/pdf`)).url).catch((e) =>
                          toast.error(e instanceof ApiError ? e.message : t('errors.generic')),
                        )
                      }
                    >
                      {t('learn.open')}
                    </Button>
                  )}
                </li>
              )}
              {l.resources.map((r) => (
                <li key={r.id} className="flex items-center gap-3 py-2">
                  <Download aria-hidden className="size-5 text-muted-foreground" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate"><bdi>{r.title}</bdi></p>
                    <p className="text-xs text-muted-foreground">{formatBytes(r.size)}</p>
                  </div>
                  <Button
                    variant="outline"
                    onClick={async () => {
                      try {
                        download((await get<{ url: string }>(`/resources/${r.id}/download`)).url)
                      } catch (e) {
                        toast.error(e instanceof ApiError ? e.message : t('errors.generic'))
                      }
                    }}
                  >
                    {t('learn.download')}
                  </Button>
                </li>
              ))}
            </ul>
          </section>
        )}

        {/* Desktop navigation (phones use the sticky bar below). */}
        <div className="hidden items-center justify-between gap-3 border-t pt-6 lg:flex">
          {l.prev_id ? (
            <Button asChild variant="outline">
              <Link to={`/lessons/${l.prev_id}`}>
                <ArrowLeft aria-hidden className="rtl:-scale-x-100" />
                {t('learn.previous')}
              </Link>
            </Button>
          ) : (
            <span />
          )}
          <Button onClick={completeAndNext} disabled={save.isPending && !l.next_id}>
            {done ? <CheckCircle2 aria-hidden /> : null}
            {l.next_id ? (done ? t('learn.next') : t('learn.complete_and_next')) : done ? t('learn.completed') : t('learn.mark_complete')}
            {l.next_id && <ArrowRight aria-hidden className="rtl:-scale-x-100" />}
          </Button>
        </div>
      </article>

      <aside className="hidden lg:sticky lg:top-24 lg:block lg:max-h-[calc(100dvh-8rem)] lg:self-start lg:overflow-y-auto">
        {outline.data && <Curriculum outline={outline.data} current={l.id} />}
      </aside>

      {/* Phone/tablet: sticky bar above the bottom navigation. */}
      <div className="fixed inset-x-0 bottom-[calc(3.5rem+var(--safe-bottom))] z-20 border-t bg-card/95 backdrop-blur lg:hidden">
        <div className="mx-auto flex max-w-3xl items-center gap-2 px-4 py-2">
          <Sheet open={sheet} onOpenChange={setSheet}>
            <SheetTrigger asChild>
              <Button variant="outline" size="icon" aria-label={t('course.syllabus')}>
                <ListTree aria-hidden />
              </Button>
            </SheetTrigger>
            <SheetContent side="bottom" className="px-4">
              <SheetHeader className="px-0">
                <SheetTitle><bdi>{l.course.title}</bdi></SheetTitle>
              </SheetHeader>
              <div className="overflow-y-auto pb-4">{outline.data && <Curriculum outline={outline.data} current={l.id} onNavigate={() => setSheet(false)} />}</div>
            </SheetContent>
          </Sheet>
          {l.prev_id && (
            <Button asChild variant="outline" size="icon" aria-label={t('learn.previous')}>
              <Link to={`/lessons/${l.prev_id}`}>
                <ArrowLeft aria-hidden className="rtl:-scale-x-100" />
              </Link>
            </Button>
          )}
          <Button className="flex-1" onClick={completeAndNext}>
            {l.next_id ? (done ? t('learn.next') : t('learn.complete_and_next')) : done ? t('learn.completed') : t('learn.mark_complete')}
            {l.next_id && <ArrowRight aria-hidden className="rtl:-scale-x-100" />}
          </Button>
        </div>
      </div>
      <p className="sr-only" aria-live="polite">
        {done ? t('learn.completed') : ''}
      </p>
      {l.duration_seconds > 0 && <span className="sr-only">{formatDuration(l.duration_seconds)}</span>}
    </div>
  )
}
