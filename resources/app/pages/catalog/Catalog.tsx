import { useInfiniteQuery, useQuery } from '@tanstack/react-query'
import { BookOpen, Search } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { CourseCard } from '@/components/course/CourseCard'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { get } from '@/lib/api'
import type { CourseCard as Course, Paginated } from '@/lib/types'

interface Filters {
  levels: { value: string; label: string }[]
  languages: { value: string; label: string }[]
  teachers: { value: number; label: string }[]
}

const selectClass = 'h-11 w-full rounded-md border border-input bg-card px-3 text-base'

export default function Catalog() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const filters = useQuery({ queryKey: ['catalog-filters'], queryFn: () => get<Filters>('/catalog/filters'), staleTime: 10 * 60_000 })
  const query = Object.fromEntries([...params].filter(([, v]) => v))

  const courses = useInfiniteQuery({
    queryKey: ['catalog', query],
    queryFn: ({ pageParam }) => get<Paginated<Course>>('/catalog/courses', { ...query, cursor: pageParam }),
    initialPageParam: undefined as string | undefined,
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })

  const set = (key: string, value: string) => {
    const next = new URLSearchParams(params)
    if (value) next.set(key, value)
    else next.delete(key)
    setParams(next, { replace: true })
  }

  const items = courses.data?.pages.flatMap((p) => p.data) ?? []

  return (
    <>
      <PageHeader title={t('nav.courses')} description={t('catalog.intro')} />
      <form
        role="search"
        className="mb-6 grid grid-cols-1 gap-3 rounded-lg border bg-card p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr]"
        onSubmit={(e) => {
          e.preventDefault()
          set('q', String(new FormData(e.currentTarget).get('q') ?? ''))
        }}
      >
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="q">{t('catalog.search')}</Label>
          <div className="relative">
            <Search aria-hidden className="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-muted-foreground" />
            <Input id="q" name="q" type="search" defaultValue={params.get('q') ?? ''} className="ps-10" />
          </div>
        </div>
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="level">{t('catalog.level')}</Label>
          <select id="level" className={selectClass} value={params.get('level') ?? ''} onChange={(e) => set('level', e.target.value)}>
            <option value="">{t('catalog.all')}</option>
            {filters.data?.levels.map((l) => (
              <option key={l.value} value={l.value}>
                {t(`course.level.${l.value}`)}
              </option>
            ))}
          </select>
        </div>
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="language">{t('catalog.language')}</Label>
          <select id="language" className={selectClass} value={params.get('language') ?? ''} onChange={(e) => set('language', e.target.value)}>
            <option value="">{t('catalog.all')}</option>
            {filters.data?.languages.map((l) => (
              <option key={l.value} value={l.value}>
                {l.label}
              </option>
            ))}
          </select>
        </div>
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="teacher">{t('catalog.teacher')}</Label>
          <select id="teacher" className={selectClass} value={params.get('teacher') ?? ''} onChange={(e) => set('teacher', e.target.value)}>
            <option value="">{t('catalog.all')}</option>
            {filters.data?.teachers.map((l) => (
              <option key={l.value} value={l.value}>
                {l.label}
              </option>
            ))}
          </select>
        </div>
      </form>

      {courses.isPending ? (
        <ListSkeleton rows={3} />
      ) : courses.isError ? (
        <ErrorState onRetry={() => courses.refetch()} />
      ) : items.length === 0 ? (
        <EmptyState
          icon={BookOpen}
          title={t('catalog.empty')}
          action={
            params.size > 0 && (
              <Button variant="outline" onClick={() => setParams({}, { replace: true })}>
                {t('catalog.clear')}
              </Button>
            )
          }
        />
      ) : (
        <>
          <h2 className="sr-only">{t('catalog.results')}</h2>
          <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
            {items.map((c) => (
              <CourseCard key={c.id} course={c} to={`/courses/${c.slug}`} />
            ))}
          </ul>
          {courses.hasNextPage && (
            <div className="mt-8 flex justify-center">
              <Button variant="outline" onClick={() => courses.fetchNextPage()} disabled={courses.isFetchingNextPage}>
                {t('common.load_more')}
              </Button>
            </div>
          )}
        </>
      )}
    </>
  )
}
