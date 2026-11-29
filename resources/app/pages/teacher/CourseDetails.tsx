import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Field } from '@/components/common/Field'
import { FileDrop } from '@/components/common/FileDrop'
import { FormAlert } from '@/components/common/FormAlert'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, patch } from '@/lib/api'
import type { Locale, MediaItem, TeacherCourse } from '@/lib/types'
import { cn } from '@/lib/utils'

const LANGS: { code: Locale; name: string; dir: 'rtl' | 'ltr' }[] = [
  { code: 'ar', name: 'العربية', dir: 'rtl' },
  { code: 'fr', name: 'Français', dir: 'ltr' },
  { code: 'en', name: 'English', dir: 'ltr' },
]
const area = 'w-full rounded-md border border-input bg-card px-3 py-2 text-base'

export function CourseDetails({ course }: { course: TeacherCourse }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [tab, setTab] = useState<Locale>(course.language)
  const [cover, setCover] = useState<MediaItem | null>(course.cover)
  const save = useMutation({
    mutationFn: (body: object) => patch<TeacherCourse>(`/teacher/courses/${course.id}`, body),
    onSuccess: (c) => qc.setQueryData(['teacher-course', String(course.id)], c),
  })
  const error = save.error instanceof ApiError ? save.error : null

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const d = new FormData(e.currentTarget)
    const pick = (field: string) => Object.fromEntries(LANGS.map((l) => [l.code, String(d.get(`${field}.${l.code}`) ?? '')]))
    save.mutate({
      title: pick('title'),
      summary: pick('summary'),
      description: pick('description'),
      outcomes: Object.fromEntries(LANGS.map((l) => [l.code, String(d.get(`outcomes.${l.code}`) ?? '').split('\n').map((s) => s.trim()).filter(Boolean)])),
      level: d.get('level'),
      cover_media_id: cover?.id ?? null,
    })
  }

  return (
    <form onSubmit={onSubmit} className="flex flex-col gap-6" noValidate>
      {save.isSuccess && <FormAlert tone="success">{t('common.saved')}</FormAlert>}
      {error && Object.keys(error.fields).length === 0 && <FormAlert>{error.message}</FormAlert>}

      <section className="flex flex-col gap-4 rounded-lg border bg-card p-5">
        <div role="tablist" aria-label={t('teacher.texts_by_language')} className="flex gap-4 border-b">
          {LANGS.map((l) => (
            <button
              key={l.code}
              type="button"
              role="tab"
              aria-selected={tab === l.code}
              aria-controls={`panel-${l.code}`}
              onClick={() => setTab(l.code)}
              className={cn('inline-flex min-h-11 items-center border-b-2 px-2 font-medium', tab === l.code ? 'border-primary text-primary' : 'border-transparent text-muted-foreground')}
            >
              {l.name}
              {l.code === course.language && <span className="ms-1 text-xs text-muted-foreground">({t('teacher.main_language')})</span>}
            </button>
          ))}
        </div>
        {LANGS.map((l) => (
          <div key={l.code} id={`panel-${l.code}`} role="tabpanel" hidden={tab !== l.code} className="flex flex-col gap-4" lang={l.code} dir={l.dir}>
            <Field label={t('teacher.course_title')} name={`title.${l.code}`} defaultValue={course.title[l.code] ?? ''} maxLength={160} required={l.code === course.language} error={error?.field(`title.${l.code}`)} />
            <Field label={t('teacher.summary')} name={`summary.${l.code}`} defaultValue={course.summary[l.code] ?? ''} maxLength={300} help={t('teacher.summary_help')} />
            <div className="flex flex-col gap-1.5">
              <Label htmlFor={`description-${l.code}`}>{t('teacher.description')}</Label>
              <textarea id={`description-${l.code}`} name={`description.${l.code}`} defaultValue={course.description[l.code] ?? ''} rows={6} className={area} />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor={`outcomes-${l.code}`}>{t('course.outcomes')}</Label>
              <textarea id={`outcomes-${l.code}`} name={`outcomes.${l.code}`} defaultValue={(course.outcomes[l.code] ?? []).join('\n')} rows={4} className={area} aria-describedby={`outcomes-help-${l.code}`} />
              <p id={`outcomes-help-${l.code}`} className="text-sm text-muted-foreground">
                {t('teacher.outcomes_help')}
              </p>
            </div>
          </div>
        ))}
      </section>

      <section className="grid grid-cols-1 gap-4 rounded-lg border bg-card p-5 md:grid-cols-2">
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="level">{t('catalog.level')}</Label>
          <select id="level" name="level" defaultValue={course.level} className="h-11 rounded-md border border-input bg-card px-3 text-base">
            {(['beginner', 'intermediate', 'advanced', 'all'] as const).map((l) => (
              <option key={l} value={l}>
                {t(`course.level.${l}`)}
              </option>
            ))}
          </select>
        </div>
        <FileDrop kind="image" label={t('teacher.cover')} current={cover} onUploaded={setCover} onClear={() => setCover(null)} />
      </section>

      <div>
        <Button type="submit" disabled={save.isPending}>
          {save.isPending && <Spinner />}
          {t('common.save')}
        </Button>
      </div>
    </form>
  )
}
