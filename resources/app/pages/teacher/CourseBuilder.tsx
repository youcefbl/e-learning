import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ExternalLink, Eye, Send } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { toast } from 'sonner'
import { StatusBadge } from '@/components/course/CourseCard'
import { FormAlert } from '@/components/common/FormAlert'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, get, post } from '@/lib/api'
import { formatDuration } from '@/lib/format'
import type { TeacherCourse } from '@/lib/types'
import { cn } from '@/lib/utils'
import { openExternal } from '@/native/external'
import { apiOrigin } from '@/native/platform'
import { CourseDetails } from '@/pages/teacher/CourseDetails'
import { Curriculum } from '@/pages/teacher/Curriculum'
import NotFound from '@/pages/NotFound'

export default function CourseBuilder() {
  const { t, i18n } = useTranslation()
  const { courseId } = useParams()
  const qc = useQueryClient()
  const [tab, setTab] = useState<'curriculum' | 'details'>('curriculum')
  const course = useQuery({ queryKey: ['teacher-course', courseId], queryFn: () => get<TeacherCourse>(`/teacher/courses/${courseId}`) })
  const submit = useMutation({
    mutationFn: () => post<TeacherCourse>(`/teacher/courses/${courseId}/submit`),
    onSuccess: (c) => {
      qc.setQueryData(['teacher-course', courseId], c)
      void qc.invalidateQueries({ queryKey: ['teacher-courses'] })
      toast.success(t('teacher.sent_for_review'))
    },
    onError: (e) => toast.error(e instanceof ApiError ? e.message : t('errors.generic')),
  })

  if (course.isPending) return <ListSkeleton rows={4} />
  if (course.error instanceof ApiError && [403, 404].includes(course.error.status)) return <NotFound />
  if (course.isError) return <ErrorState onRetry={() => course.refetch()} />

  const c = course.data
  const lang = (i18n.resolvedLanguage ?? 'ar') as keyof typeof c.title
  const title = c.title[lang] || c.title[c.language] || Object.values(c.title).find(Boolean) || ''

  return (
    <>
      <Link to="/courses" className="mb-2 inline-flex min-h-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('nav.my_courses')}
      </Link>
      <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <div className="mb-2 flex flex-wrap items-center gap-2">
            <StatusBadge status={c.status} />
            <span className="text-sm text-muted-foreground">
              {t('course.lessons', { count: c.lessons_count })}
              {c.duration_seconds > 0 && ` · ${formatDuration(c.duration_seconds)}`}
            </span>
          </div>
          <h1 className="text-2xl font-semibold"><bdi>{title}</bdi></h1>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" asChild>
            <Link to={`/courses/${c.slug}`}>
              <Eye aria-hidden />
              {t('teacher.preview_as_student')}
            </Link>
          </Button>
          {c.status === 'published' && (
            <Button variant="outline" onClick={() => openExternal(`${apiOrigin()}/courses/${c.slug}`)}>
              <ExternalLink aria-hidden />
              {t('teacher.view_public_page')}
            </Button>
          )}
          {c.status === 'draft' && (
            <Button onClick={() => submit.mutate()} disabled={submit.isPending}>
              {submit.isPending ? <Spinner /> : <Send aria-hidden className="rtl:-scale-x-100" />}
              {t('teacher.submit_for_review')}
            </Button>
          )}
        </div>
      </header>

      {c.review_note && c.status === 'draft' && (
        <div className="mb-6">
          <FormAlert>
            <strong className="block">{t('teacher.review_note')}</strong>
            {c.review_note}
          </FormAlert>
        </div>
      )}
      {c.status === 'review' && (
        <div className="mb-6">
          <FormAlert tone="success">{t('teacher.in_review_help')}</FormAlert>
        </div>
      )}

      <div role="tablist" aria-label={t('teacher.course_sections')} className="mb-6 flex gap-6 border-b">
        {(['curriculum', 'details'] as const).map((k) => (
          <button
            key={k}
            role="tab"
            id={`tab-${k}`}
            aria-selected={tab === k}
            aria-controls={`tabpanel-${k}`}
            onClick={() => setTab(k)}
            className={cn('inline-flex min-h-11 items-center border-b-2 px-2 font-medium', tab === k ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground')}
          >
            {t(`teacher.tab_${k}`)}
          </button>
        ))}
      </div>
      <div role="tabpanel" id={`tabpanel-${tab}`} aria-labelledby={`tab-${tab}`}>
        {tab === 'curriculum' ? <Curriculum course={c} /> : <CourseDetails course={c} />}
      </div>
    </>
  )
}
