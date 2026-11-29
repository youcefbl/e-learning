import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, CheckCircle2, ChevronDown, FileText, Lock, PlayCircle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import { FormAlert } from '@/components/common/FormAlert'
import { ProgressBar } from '@/components/common/Progress'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, get, post } from '@/lib/api'
import { formatDuration } from '@/lib/format'
import type { CourseDetail, Outline } from '@/lib/types'
import NotFound from '@/pages/NotFound'

/** Course page in the app: description, syllabus with progress, and the right call to action. */
export default function CourseView() {
  const { t } = useTranslation()
  const { slug } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const course = useQuery({ queryKey: ['course', slug], queryFn: () => get<CourseDetail>(`/catalog/courses/${slug}`) })
  const outline = useQuery({ queryKey: ['outline', slug], queryFn: () => get<Outline>(`/courses/${slug}/outline`), retry: false })
  const enroll = useMutation({
    mutationFn: () => post(`/courses/${course.data!.id}/enroll`),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['outline', slug] })
      void qc.invalidateQueries({ queryKey: ['home'] })
      const first = outline.data?.modules[0]?.lessons[0]
      if (first) navigate(`/lessons/${first.id}`)
    },
    onError: (e) => toast.error(e instanceof ApiError ? e.message : t('errors.generic')),
  })

  if (course.isPending) return <ListSkeleton rows={4} />
  if (course.error instanceof ApiError && course.error.status === 404) return <NotFound />
  if (course.isError) return <ErrorState onRetry={() => course.refetch()} />

  const c = course.data
  const o = outline.data
  const lessons = o?.modules.flatMap((m) => m.lessons) ?? []
  const resume = o?.enrollment?.resume_lesson?.id ?? o?.enrollment?.last_lesson?.id ?? lessons.find((l) => !l.completed && !l.locked)?.id ?? lessons[0]?.id
  const completedById = new Map(lessons.map((l) => [l.id, l]))

  const cta = () => {
    if (!o) return null
    if (o.access.can_learn && resume)
      return (
        <Button asChild size="lg" className="w-full">
          <Link to={`/lessons/${resume}`}>{o.enrollment && o.enrollment.progress_percent > 0 ? t('learn.continue') : t('learn.start')}</Link>
        </Button>
      )
    if (o.access.can_enroll)
      return (
        <Button size="lg" className="w-full" onClick={() => enroll.mutate()} disabled={enroll.isPending}>
          {enroll.isPending && <Spinner />}
          {t('learn.join_course')}
        </Button>
      )
    return (
      <div className="flex flex-col gap-3">
        <FormAlert>{t(`learn.reason.${o.access.reason ?? 'subscription_required'}`)}</FormAlert>
        <Button asChild size="lg" className="w-full">
          <Link to="/subscription">{t('subscription.see_plans')}</Link>
        </Button>
      </div>
    )
  }

  return (
    <article className="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
      <div className="flex flex-col gap-8">
        <header className="flex flex-col gap-3">
          <Link to="/courses" className="inline-flex min-h-11 min-w-11 w-fit items-center text-sm text-muted-foreground hover:text-foreground">
            {t('nav.courses')}
          </Link>
          <h1 className="text-2xl font-semibold"><bdi>{c.title}</bdi></h1>
          {c.summary && <p className="max-w-[68ch] text-lg text-muted-foreground"><bdi>{c.summary}</bdi></p>}
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <Badge className="bg-primary-soft text-primary">{t(`course.level.${c.level}`)}</Badge>
            <span>{c.teachers.map((x) => x.name).join(', ')}</span>
            <span className="text-muted-foreground">
              · {t('course.lessons', { count: c.lessons_count })}
              {c.duration_seconds > 0 && ` · ${formatDuration(c.duration_seconds)}`}
            </span>
          </div>
          {c.status && c.status !== 'published' && (
            <FormAlert tone="info">{t(c.status === 'archived' ? 'learn.archived_note' : 'learn.preview_note')}</FormAlert>
          )}
        </header>

        {c.outcomes.length > 0 && (
          <section aria-labelledby="h-outcomes" className="rounded-lg border bg-card p-5">
            <h2 id="h-outcomes" className="mb-4 text-lg font-semibold">
              {t('course.outcomes')}
            </h2>
            <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              {c.outcomes.map((x) => (
                <li key={x} className="flex gap-2">
                  <Check aria-hidden className="mt-1 size-4 shrink-0 text-primary" />
                  <span dir="auto">{x}</span>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section aria-labelledby="h-syllabus">
          <h2 id="h-syllabus" className="mb-4 text-lg font-semibold">
            {t('course.syllabus')}
          </h2>
          <ol className="flex flex-col gap-3">
            {c.modules.map((m, i) => (
              <li key={m.id} className="rounded-lg border bg-card">
                <details open={i === 0} className="group">
                  <summary className="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-medium">
                    <span><bdi>{m.title}</bdi></span>
                    <span className="flex items-center gap-2 text-sm font-normal text-muted-foreground">
                      {t('course.lessons', { count: m.lessons.length })}
                      <ChevronDown aria-hidden className="size-4 transition-transform group-open:rotate-180" />
                    </span>
                  </summary>
                  <ul className="border-t">
                    {m.lessons.map((l) => {
                      const state = completedById.get(l.id)
                      const open = state ? !state.locked : l.is_preview
                      const Icon = state?.completed ? CheckCircle2 : !open ? Lock : l.type === 'video' ? PlayCircle : FileText
                      const row = (
                        <>
                          <Icon aria-hidden className={`size-4 shrink-0 ${state?.completed ? 'text-success' : 'text-muted-foreground'}`} />
                          <span className="flex-1"><bdi>{l.title}</bdi></span>
                          {state?.completed && <span className="sr-only">{t('learn.completed')}</span>}
                          {l.is_preview && !o?.access.can_learn && <Badge className="bg-primary-soft text-primary">{t('course.preview')}</Badge>}
                          {l.duration_seconds > 0 && <span className="text-muted-foreground">{formatDuration(l.duration_seconds)}</span>}
                        </>
                      )
                      return (
                        <li key={l.id}>
                          {open ? (
                            <Link to={`/lessons/${l.id}`} className="flex min-h-12 items-center gap-3 px-4 py-2 text-sm hover:bg-accent">
                              {row}
                            </Link>
                          ) : (
                            <div className="flex min-h-12 items-center gap-3 px-4 py-2 text-sm text-muted-foreground">{row}</div>
                          )}
                        </li>
                      )
                    })}
                  </ul>
                </details>
              </li>
            ))}
          </ol>
        </section>

        {c.description && (
          <section aria-labelledby="h-about">
            <h2 id="h-about" className="mb-3 text-lg font-semibold">
              {t('course.about')}
            </h2>
            <p dir="auto" className="max-w-[68ch] whitespace-pre-line">{c.description}</p>
          </section>
        )}
      </div>
      <aside className="flex flex-col gap-4 lg:sticky lg:top-24 lg:self-start">
        <div className="overflow-hidden rounded-lg border bg-card">
          {c.cover_url && <img src={c.cover_url} alt="" className="aspect-video w-full object-cover" />}
          <div className="flex flex-col gap-4 p-4">
            {o?.enrollment && <ProgressBar value={o.enrollment.progress_percent} label={t('learn.course_progress')} />}
            {outline.isPending ? <ListSkeleton rows={1} /> : cta()}
          </div>
        </div>
      </aside>
    </article>
  )
}
