import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Bell, CalendarClock, CreditCard, ShieldAlert, Video } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { get, post } from '@/lib/api'
import { formatDate, formatRelative, isolate } from '@/lib/format'
import type { NotificationItem, Paginated } from '@/lib/types'
import { cn } from '@/lib/utils'

/** Text for each notification type (the server sends data, the app words it in the user's language). */
function useDescribe() {
  const { t } = useTranslation()
  return (n: NotificationItem) => {
    const d = n.data as Record<string, string | number>
    switch (n.type) {
      case 'live.reminder':
        return { icon: CalendarClock, text: t('notifications.live_reminder', { title: isolate(String(d.title ?? '')), when: formatRelative(String(d.starts_at)) }) }
      case 'live.cancelled':
        return { icon: Video, text: t('notifications.live_cancelled', { title: isolate(String(d.title ?? '')) }) }
      case 'live.rescheduled':
        return { icon: Video, text: t('notifications.live_rescheduled', { title: isolate(String(d.title ?? '')) }) }
      case 'live.sync_failed':
        return { icon: Video, text: t('notifications.live_sync_failed', { title: isolate(String(d.title ?? '')) }) }
      case 'subscription.activated':
        return { icon: CreditCard, text: t('notifications.subscription_activated', { plan: isolate(String(d.plan ?? '')), date: formatDate(String(d.paid_until)) }) }
      case 'subscription.expiring':
        return { icon: CreditCard, text: t('notifications.subscription_expiring', { count: Number(d.days_left) }) }
      case 'security.new_device':
        return { icon: ShieldAlert, text: t('notifications.new_device', { device: isolate(String(d.device ?? '')) }) }
      default:
        return { icon: Bell, text: String(d.title ?? t('notifications.generic')) }
    }
  }
}

export default function Notifications() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const describe = useDescribe()
  const list = useInfiniteQuery({
    queryKey: ['notifications'],
    queryFn: ({ pageParam }) => get<Paginated<NotificationItem>>('/notifications', { cursor: pageParam }),
    initialPageParam: undefined as string | undefined,
    getNextPageParam: (l) => l.meta.next_cursor ?? undefined,
  })
  const readAll = useMutation({
    mutationFn: () => post('/notifications/read-all'),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['notifications'] })
      void qc.invalidateQueries({ queryKey: ['badges'] })
    },
  })
  const items = list.data?.pages.flatMap((p) => p.data) ?? []

  const open = async (n: NotificationItem) => {
    if (!n.read) {
      await post(`/notifications/${n.id}/read`)
      void qc.invalidateQueries({ queryKey: ['badges'] })
      void qc.invalidateQueries({ queryKey: ['notifications'] })
    }
    const url = typeof n.data.url === 'string' ? n.data.url.replace(/^\/app/, '') : null
    if (url) navigate(url || '/')
  }

  return (
    <>
      <PageHeader
        title={t('notifications.title')}
        actions={items.some((n) => !n.read) && <Button variant="outline" onClick={() => readAll.mutate()}>{t('notifications.read_all')}</Button>}
      />
      {list.isPending ? (
        <ListSkeleton rows={4} />
      ) : list.isError ? (
        <ErrorState onRetry={() => list.refetch()} />
      ) : items.length === 0 ? (
        <EmptyState icon={Bell} title={t('notifications.empty')} />
      ) : (
        <ul className="flex max-w-2xl flex-col divide-y rounded-lg border bg-card">
          {items.map((n) => {
            const { icon: Icon, text } = describe(n)
            return (
              <li key={n.id}>
                <button type="button" onClick={() => open(n)} className={cn('flex min-h-16 w-full items-start gap-3 px-4 py-3 text-start hover:bg-accent', !n.read && 'bg-primary-soft/50')}>
                  <Icon aria-hidden className={cn('mt-0.5 size-5 shrink-0', n.read ? 'text-muted-foreground' : 'text-primary')} />
                  <span className="flex-1">
                    <span className={cn('block', !n.read && 'font-medium')}>{text}</span>
                    <span className="text-sm text-muted-foreground">{formatRelative(n.created_at)}</span>
                  </span>
                  {!n.read && <span className="sr-only">{t('notifications.unread')}</span>}
                </button>
              </li>
            )
          })}
        </ul>
      )}
      {list.hasNextPage && (
        <div className="mt-6 flex justify-center">
          <Button variant="outline" onClick={() => list.fetchNextPage()}>
            {t('common.load_more')}
          </Button>
        </div>
      )}
    </>
  )
}
