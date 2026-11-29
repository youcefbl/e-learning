import { useInfiniteQuery } from '@tanstack/react-query'
import { CalendarPlus, Video } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { LiveClassCard } from '@/components/live/LiveClassCard'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { get } from '@/lib/api'
import { hasRole, useAuth } from '@/lib/auth'
import type { LiveClassItem, Paginated } from '@/lib/types'
import { cn } from '@/lib/utils'

export default function LiveList() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const scope = params.get('scope') === 'past' ? 'past' : 'upcoming'
  const teacher = hasRole(user, 'teacher')

  const list = useInfiniteQuery({
    queryKey: ['live', scope],
    queryFn: ({ pageParam }) => get<Paginated<LiveClassItem>>('/live-classes', { scope, cursor: pageParam }),
    initialPageParam: undefined as string | undefined,
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
    refetchInterval: 60_000,
  })
  const items = list.data?.pages.flatMap((p) => p.data) ?? []

  const tab = (key: 'upcoming' | 'past') => (
    <button
      role="tab"
      aria-selected={scope === key}
      onClick={() => setParams(key === 'past' ? { scope: 'past' } : {}, { replace: true })}
      className={cn('inline-flex min-h-11 items-center border-b-2 px-2 font-medium', scope === key ? 'border-primary text-primary' : 'border-transparent text-muted-foreground')}
    >
      {t(`live.tab_${key}`)}
    </button>
  )

  return (
    <>
      <PageHeader
        title={t('nav.live')}
        description={t('live.intro')}
        actions={
          teacher && (
            <Button asChild>
              <Link to="/live/new">
                <CalendarPlus aria-hidden />
                {t('live.schedule')}
              </Link>
            </Button>
          )
        }
      />
      <div role="tablist" aria-label={t('nav.live')} className="mb-6 flex gap-6 border-b">
        {tab('upcoming')}
        {tab('past')}
      </div>
      {list.isPending ? (
        <ListSkeleton rows={3} />
      ) : list.isError ? (
        <ErrorState onRetry={() => list.refetch()} />
      ) : items.length === 0 ? (
        <EmptyState icon={Video} title={scope === 'past' ? t('live.no_past') : t('home.no_live')} body={scope === 'upcoming' ? (teacher ? t('live.no_upcoming_teacher') : t('live.no_upcoming_student')) : undefined} />
      ) : (
        <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {items.map((c) => (
            <li key={c.id}>
              <LiveClassCard c={c} />
            </li>
          ))}
        </ul>
      )}
      {list.hasNextPage && (
        <div className="mt-8 flex justify-center">
          <Button variant="outline" onClick={() => list.fetchNextPage()}>
            {t('common.load_more')}
          </Button>
        </div>
      )}
    </>
  )
}
