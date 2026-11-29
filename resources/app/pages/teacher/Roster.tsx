import { useInfiniteQuery } from '@tanstack/react-query'
import { ArrowLeft, Users } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { ProgressBar } from '@/components/common/Progress'
import { UserAvatar } from '@/components/common/UserAvatar'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, get } from '@/lib/api'
import { formatRelative } from '@/lib/format'
import NotFound from '@/pages/NotFound'

interface Roster {
  group: { id: number; name: string; course: string }
  past_classes: number
  data: { id: number; name: string; email: string; avatar_url: string | null; progress_percent: number; last_activity_at: string | null; completed: boolean; classes_attended: number; classes_clicked: number }[]
  meta: { total: number; current_page: number; last_page: number }
}

export default function RosterPage() {
  const { t } = useTranslation()
  const { groupId } = useParams()
  const q = useInfiniteQuery({
    queryKey: ['roster', groupId],
    queryFn: ({ pageParam }) => get<Roster>(`/teacher/groups/${groupId}/roster?page=${pageParam}`),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  })

  if (q.isPending) return <ListSkeleton rows={4} />
  if (q.error instanceof ApiError && q.error.status === 404) return <NotFound />
  if (q.isError) return <ErrorState onRetry={() => q.refetch()} />
  const first = q.data.pages[0]
  const r = { ...first, data: q.data.pages.flatMap((p) => p.data) }

  return (
    <>
      <Link to="/" className="mb-2 inline-flex min-h-11 min-w-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('nav.home')}
      </Link>
      <header className="mb-6">
        <p className="text-sm text-muted-foreground">{r.group.course}</p>
        <h1 className="text-2xl font-semibold"><bdi>{r.group.name}</bdi></h1>
        <p className="mt-1 text-muted-foreground">{t('roster.summary', { students: r.meta.total, classes: r.past_classes })}</p>
      </header>
      {r.data.length === 0 ? (
        <EmptyState icon={Users} title={t('roster.empty')} />
      ) : (
        <ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
          {r.data.map((s) => (
            <li key={s.id} className="flex flex-col gap-3 rounded-lg border bg-card p-4">
              <div className="flex items-center gap-3">
                <UserAvatar user={s} />
                <div className="min-w-0 flex-1">
                  <p className="truncate font-medium"><bdi>{s.name}</bdi></p>
                  <p className="truncate text-sm text-muted-foreground">
                    {s.last_activity_at ? t('roster.last_active', { when: formatRelative(s.last_activity_at) }) : t('roster.never_active')}
                  </p>
                </div>
              </div>
              <ProgressBar value={s.progress_percent} label={t('learn.course_progress')} />
              <p className="text-sm text-muted-foreground">
                {t('roster.attended', { n: s.classes_attended, total: r.past_classes })}
                {s.classes_clicked > 0 && ` · ${t('roster.clicked', { n: s.classes_clicked })}`}
              </p>
            </li>
          ))}
        </ul>
      )}
      {q.hasNextPage && (
        <div className="mt-4 flex justify-center">
          <Button variant="outline" onClick={() => q.fetchNextPage()} disabled={q.isFetchingNextPage}>
            {q.isFetchingNextPage && <Spinner />}
            {t('common.load_more')}
          </Button>
        </div>
      )}
    </>
  )
}
