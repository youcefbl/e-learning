import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Check, CloudOff, Loader2, Trash2 } from 'lucide-react'
import { useCallback, useId, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Link, useParams } from 'react-router'
import { FileDrop } from '@/components/common/FileDrop'
import { Field } from '@/components/common/Field'
import { RichText } from '@/components/common/RichText'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { useAutosave } from '@/hooks/use-autosave'
import { ApiError, del, get, patch, post } from '@/lib/api'
import { formatBytes } from '@/lib/format'
import type { TeacherCourse, TeacherLesson } from '@/lib/types'
import NotFound from '@/pages/NotFound'

type Editable = Pick<TeacherLesson, 'title' | 'body' | 'transcript' | 'duration_seconds' | 'is_preview' | 'pdf_view_only' | 'type'> & {
  video_media_id: number | null
  pdf_media_id: number | null
}

function SaveStatus({ state }: { state: ReturnType<typeof useAutosave>['state'] }) {
  const { t } = useTranslation()
  const map = {
    idle: null,
    pending: { icon: null, text: t('autosave.pending'), cls: 'text-muted-foreground' },
    saving: { icon: <Loader2 aria-hidden className="size-4 animate-spin" />, text: t('autosave.saving'), cls: 'text-muted-foreground' },
    saved: { icon: <Check aria-hidden className="size-4" />, text: t('autosave.saved'), cls: 'text-success' },
    error: { icon: <CloudOff aria-hidden className="size-4" />, text: t('autosave.error'), cls: 'text-destructive' },
  }[state]
  return (
    <p aria-live="polite" className={`flex items-center gap-1.5 text-sm empty:hidden ${map?.cls ?? ''}`}>
      {map?.icon}
      {map?.text}
    </p>
  )
}

function Editor({ lesson, course }: { lesson: TeacherLesson; course: TeacherCourse }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const bodyLabel = useId()
  const [l, setL] = useState(lesson)
  const dir = course.language === 'ar' ? 'rtl' : 'ltr'

  const save = useCallback(
    async (changes: Partial<Editable>) => {
      const fresh = await patch<TeacherLesson>(`/teacher/lessons/${lesson.id}`, changes)
      setL((cur) => ({ ...cur, video: fresh.video, pdf: fresh.pdf, resources: fresh.resources }))
      void qc.invalidateQueries({ queryKey: ['teacher-course', String(course.id)] })
    },
    [lesson.id, course.id, qc],
  )
  const auto = useAutosave<Editable>(save)

  const set = <K extends keyof Editable>(key: K, value: Editable[K], immediate = false) => {
    setL((cur) => ({ ...cur, [key]: value }))
    auto.change({ [key]: value } as Partial<Editable>, immediate)
  }

  const minutes = Math.round(l.duration_seconds / 60)

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
      <div className="flex flex-col gap-5">
        <Field label={t('teacher.lesson_title')} value={l.title} onChange={(e) => set('title', e.target.value)} maxLength={160} dir={dir} />
        <div className="flex flex-col gap-1.5">
          <span id={bodyLabel} className="text-sm font-medium">
            {t('teacher.lesson_body')}
          </span>
          <RichText value={l.body ?? ''} onChange={(html) => set('body', html)} dir={dir} labelId={bodyLabel} />
        </div>
        <FileDrop
          kind="video"
          label={t('teacher.video')}
          current={l.video}
          onUploaded={(m) => {
            setL((cur) => ({ ...cur, video: m }))
            set('video_media_id', m.id, true)
          }}
          onClear={() => {
            setL((cur) => ({ ...cur, video: null }))
            set('video_media_id', null, true)
          }}
        />
        {l.video && (
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="transcript">{t('teacher.transcript')}</Label>
            <textarea id="transcript" rows={5} dir={dir} value={l.transcript ?? ''} onChange={(e) => set('transcript', e.target.value)} className="w-full rounded-md border border-input bg-card px-3 py-2 text-base" aria-describedby="transcript-help" />
            <p id="transcript-help" className="text-sm text-muted-foreground">
              {t('teacher.transcript_help')}
            </p>
          </div>
        )}
        <FileDrop
          kind="pdf"
          label={t('teacher.pdf')}
          current={l.pdf}
          onUploaded={(m) => {
            setL((cur) => ({ ...cur, pdf: m }))
            set('pdf_media_id', m.id, true)
          }}
          onClear={() => {
            setL((cur) => ({ ...cur, pdf: null }))
            set('pdf_media_id', null, true)
          }}
        />
        {l.pdf && (
          <div className="flex items-start gap-3">
            <Checkbox id="pdf-view-only" className="mt-3 size-5" checked={l.pdf_view_only} onCheckedChange={(v) => set('pdf_view_only', v === true, true)} />
            <div className="flex min-h-11 flex-col justify-center">
              <Label htmlFor="pdf-view-only" className="font-normal">
                {t('teacher.pdf_view_only')}
              </Label>
              <p className="text-sm text-muted-foreground">{t('teacher.pdf_view_only_help')}</p>
            </div>
          </div>
        )}
      </div>

      <aside className="flex flex-col gap-5 lg:sticky lg:top-24 lg:self-start">
        <div className="flex flex-col gap-4 rounded-lg border bg-card p-4">
          <SaveStatus state={auto.state} />
          <Field
            label={t('teacher.duration_minutes')}
            type="number"
            inputMode="numeric"
            min={0}
            max={600}
            value={minutes}
            onChange={(e) => set('duration_seconds', Math.max(0, Number(e.target.value) || 0) * 60)}
          />
          <div className="flex min-h-11 items-center gap-3">
            <Checkbox id="preview" className="size-5" checked={l.is_preview} onCheckedChange={(v) => set('is_preview', v === true, true)} />
            <Label htmlFor="preview" className="font-normal">
              {t('teacher.free_preview')}
            </Label>
          </div>
        </div>
        <Resources lesson={l} onChange={(resources) => setL((cur) => ({ ...cur, resources }))} />
      </aside>
    </div>
  )
}

function Resources({ lesson, onChange }: { lesson: TeacherLesson; onChange: (r: TeacherLesson['resources']) => void }) {
  const { t } = useTranslation()
  return (
    <section aria-labelledby="h-resources" className="flex flex-col gap-3 rounded-lg border bg-card p-4">
      <h2 id="h-resources" className="font-semibold">
        {t('teacher.resources')}
      </h2>
      {lesson.resources.length === 0 ? (
        <p className="text-sm text-muted-foreground">{t('teacher.no_resources')}</p>
      ) : (
        <ul className="divide-y">
          {lesson.resources.map((r) => (
            <li key={r.id} className="flex items-center gap-2 py-2">
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium"><bdi>{r.title}</bdi></p>
                <p className="text-xs text-muted-foreground">{formatBytes(r.media.size)}</p>
              </div>
              <Button
                variant="ghost"
                size="icon"
                aria-label={t('common.delete')}
                onClick={async () => {
                  try {
                    await del(`/teacher/resources/${r.id}`)
                    onChange(lesson.resources.filter((x) => x.id !== r.id))
                  } catch (e) {
                    toast.error(e instanceof ApiError ? e.message : t('errors.generic'))
                  }
                }}
              >
                <Trash2 aria-hidden />
              </Button>
            </li>
          ))}
        </ul>
      )}
      <FileDrop
        kind="file"
        label={t('teacher.add_resource')}
        onUploaded={async (m) => {
          const fresh = await post<TeacherLesson>(`/teacher/lessons/${lesson.id}/resources`, { media_id: m.id })
          onChange(fresh.resources)
        }}
      />
    </section>
  )
}

export default function LessonEditor() {
  const { t } = useTranslation()
  const { courseId, lessonId } = useParams()
  const course = useQuery({ queryKey: ['teacher-course', courseId], queryFn: () => get<TeacherCourse>(`/teacher/courses/${courseId}`) })
  const lesson = useQuery({ queryKey: ['teacher-lesson', lessonId], queryFn: () => get<TeacherLesson>(`/teacher/lessons/${lessonId}`), gcTime: 0 })

  if (course.isPending || lesson.isPending) return <ListSkeleton rows={4} />
  if ([course.error, lesson.error].some((e) => e instanceof ApiError && [403, 404].includes(e.status))) return <NotFound />
  if (course.isError || lesson.isError) return <ErrorState onRetry={() => lesson.refetch()} />

  return (
    <>
      <Link to={`/teach/${courseId}`} className="mb-2 inline-flex min-h-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('teacher.back_to_course')}
      </Link>
      <h1 className="mb-6 text-2xl font-semibold">{t('teacher.edit_lesson')}</h1>
      <Editor key={lesson.data.id} lesson={lesson.data} course={course.data} />
    </>
  )
}
