import { useInfiniteQuery, useMutation } from '@tanstack/react-query'
import { BookPlus, Plus } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { CourseCard } from '@/components/course/CourseCard'
import { Field } from '@/components/common/Field'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, get, post } from '@/lib/api'
import type { CourseCard as Course, Locale, Paginated, TeacherCourse } from '@/lib/types'

const LANGS: Record<Locale, string> = { ar: 'العربية', fr: 'Français', en: 'English' }
const selectClass = 'h-11 w-full rounded-md border border-input bg-card px-3 text-base'

function NewCourseDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const [language, setLanguage] = useState<Locale>((i18n.resolvedLanguage as Locale) ?? 'ar')
  const create = useMutation({
    mutationFn: (body: object) => post<TeacherCourse>('/teacher/courses', body),
    onSuccess: (course) => navigate(`/teach/${course.id}`),
  })
  const error = create.error instanceof ApiError ? create.error : null

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const d = new FormData(e.currentTarget)
    create.mutate({ title: { [language]: d.get('title') }, language, level: d.get('level') })
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>{t('teacher.new_course')}</DialogTitle>
            <DialogDescription>{t('teacher.new_course_help')}</DialogDescription>
          </DialogHeader>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="nc-language">{t('teacher.course_language')}</Label>
            <select id="nc-language" className={selectClass} value={language} onChange={(e) => setLanguage(e.target.value as Locale)}>
              {(Object.keys(LANGS) as Locale[]).map((l) => (
                <option key={l} value={l}>
                  {LANGS[l]}
                </option>
              ))}
            </select>
          </div>
          <Field label={t('teacher.course_title')} name="title" required dir={language === 'ar' ? 'rtl' : 'ltr'} error={error?.field(`title.${language}`) ?? error?.field('title')} />
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="nc-level">{t('catalog.level')}</Label>
            <select id="nc-level" name="level" className={selectClass} defaultValue="beginner">
              {(['beginner', 'intermediate', 'advanced', 'all'] as const).map((l) => (
                <option key={l} value={l}>
                  {t(`course.level.${l}`)}
                </option>
              ))}
            </select>
          </div>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => onOpenChange(false)}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={create.isPending}>
              {create.isPending && <Spinner />}
              {t('teacher.create')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

export default function MyCourses() {
  const { t } = useTranslation()
  const [creating, setCreating] = useState(false)
  const courses = useInfiniteQuery({
    queryKey: ['teacher-courses'],
    queryFn: ({ pageParam }) => get<Paginated<Course>>('/teacher/courses', { cursor: pageParam }),
    initialPageParam: undefined as string | undefined,
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })
  const items = courses.data?.pages.flatMap((p) => p.data) ?? []

  return (
    <>
      <PageHeader
        title={t('nav.my_courses')}
        description={t('teacher.my_courses_intro')}
        actions={
          <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden />
            {t('teacher.new_course')}
          </Button>
        }
      />
      {courses.isPending ? (
        <ListSkeleton rows={3} />
      ) : courses.isError ? (
        <ErrorState onRetry={() => courses.refetch()} />
      ) : items.length === 0 ? (
        <EmptyState
          icon={BookPlus}
          title={t('home.no_courses_teacher')}
          body={t('home.no_courses_teacher_body')}
          action={<Button onClick={() => setCreating(true)}>{t('teacher.new_course')}</Button>}
        />
      ) : (
        <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
          {items.map((c) => (
            <CourseCard key={c.id} course={c} to={`/teach/${c.id}`} />
          ))}
        </ul>
      )}
      {courses.hasNextPage && (
        <div className="mt-8 flex justify-center">
          <Button variant="outline" onClick={() => courses.fetchNextPage()}>
            {t('common.load_more')}
          </Button>
        </div>
      )}
      <NewCourseDialog open={creating} onOpenChange={setCreating} />
    </>
  )
}
