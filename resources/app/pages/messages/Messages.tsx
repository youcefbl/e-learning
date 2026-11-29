import { useInfiniteQuery, useMutation, useQuery } from '@tanstack/react-query'
import { Headset, MessageCircle, Users } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { get } from '@/lib/api'
import { hasRole, useAuth } from '@/lib/auth'
import { formatRelative, textDir } from '@/lib/format'
import type { ConversationItem, Paginated } from '@/lib/types'
import { cn } from '@/lib/utils'
import Thread from '@/pages/messages/Thread'

function Row({ c, active }: { c: ConversationItem; active: boolean }) {
  const { t } = useTranslation()
  const Icon = c.type === 'group' ? Users : Headset
  return (
    <li>
      <Link
        to={`/messages/${c.id}`}
        aria-current={active ? 'page' : undefined}
        className={cn('flex min-h-16 items-center gap-3 rounded-md px-3 py-2 hover:bg-accent', active && 'bg-primary-soft hover:bg-primary-soft')}
      >
        <span aria-hidden className="grid grid-cols-1 size-10 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground">
          <Icon className="size-5" />
        </span>
        <span className="min-w-0 flex-1">
          <span className="flex items-baseline justify-between gap-2">
            <span className={cn('truncate', c.unread > 0 ? 'font-semibold' : 'font-medium')}><bdi>{c.title}</bdi></span>
            {c.last_message && <span className="shrink-0 text-xs text-muted-foreground">{formatRelative(c.last_message.created_at)}</span>}
          </span>
          <span className="flex items-center justify-between gap-2">
            <span dir={textDir(c.last_message ? (c.last_message.body ?? '') : c.subtitle)} className="truncate text-sm text-muted-foreground">
              {c.last_message ? (
                <>
                  {c.last_message.user && <><bdi>{c.last_message.user}</bdi>: </>}
                  <bdi>{c.last_message.body ?? t('messages.deleted')}</bdi>
                </>
              ) : (
                <bdi>{c.subtitle}</bdi>
              )}
            </span>
            {c.unread > 0 && (
              <span className="grid grid-cols-1 min-w-6 shrink-0 place-items-center rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground">
                {c.unread}
                <span className="sr-only"> {t('messages.unread')}</span>
              </span>
            )}
          </span>
        </span>
      </Link>
    </li>
  )
}

export default function Messages() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const navigate = useNavigate()
  const { id } = useParams()
  const [params, setParams] = useSearchParams()
  const activeId = id ? Number(id) : null
  const canSupport = !!user?.permissions?.includes('support.reply') || hasRole(user, 'admin')
  const tab = canSupport && params.get('tab') === 'support' ? 'support' : 'chats'

  const chats = useQuery({ queryKey: ['conversations'], queryFn: () => get<{ data: ConversationItem[] }>('/conversations'), refetchInterval: 60_000 })
  const inbox = useInfiniteQuery({
    queryKey: ['support-inbox', params.get('status') ?? 'open'],
    queryFn: ({ pageParam }) => get<Paginated<ConversationItem>>('/support/inbox', { status: params.get('status') ?? 'open', cursor: pageParam }),
    initialPageParam: undefined as string | undefined,
    getNextPageParam: (l) => l.meta.next_cursor ?? undefined,
    enabled: tab === 'support',
    refetchInterval: 60_000,
  })
  const contact = useMutation({
    mutationFn: () => get<ConversationItem>('/support/conversation'),
    onSuccess: (c) => navigate(`/messages/${c.id}`),
  })

  const isStudent = hasRole(user, 'student')
  const list = tab === 'support' ? inbox.data?.pages.flatMap((p) => p.data) ?? [] : chats.data?.data ?? []
  const loading = tab === 'support' ? inbox.isPending : chats.isPending
  const failed = tab === 'support' ? inbox.isError : chats.isError

  return (
    <div className="-mx-4 -mt-6 grid grid-cols-1 h-[calc(100dvh-7.5rem-var(--safe-top)-var(--safe-bottom))] overflow-hidden border-y bg-card md:-mx-6 lg:mx-0 lg:mt-0 lg:h-[calc(100dvh-8rem)] lg:grid-cols-[22rem_minmax(0,1fr)] lg:rounded-lg lg:border">
      <aside className={cn('flex min-h-0 flex-col border-e', activeId && 'hidden lg:flex')}>
        <div className="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
          <h1 className="text-lg font-semibold">{t('nav.messages')}</h1>
          {isStudent && (
            <Button variant="outline" size="sm" className="min-h-11" onClick={() => contact.mutate()} disabled={contact.isPending}>
              <Headset aria-hidden /> {t('messages.contact_school')}
            </Button>
          )}
        </div>
        {canSupport && (
          <div role="tablist" className="flex gap-4 border-b px-4">
            {(['chats', 'support'] as const).map((k) => (
              <button
                key={k}
                role="tab"
                aria-selected={tab === k}
                onClick={() => setParams(k === 'support' ? { tab: 'support' } : {}, { replace: true })}
                className={cn('inline-flex min-h-11 items-center border-b-2 px-1 text-sm font-medium', tab === k ? 'border-primary text-primary' : 'border-transparent text-muted-foreground')}
              >
                {t(`messages.tab_${k}`)}
              </button>
            ))}
          </div>
        )}
        <div className="min-h-0 flex-1 overflow-y-auto p-2">
          {loading ? (
            <ListSkeleton rows={4} />
          ) : failed ? (
            <ErrorState onRetry={() => (tab === 'support' ? inbox.refetch() : chats.refetch())} />
          ) : list.length === 0 ? (
            <EmptyState icon={MessageCircle} title={tab === 'support' ? t('messages.inbox_empty') : t('messages.no_conversations')} body={tab === 'support' ? undefined : t('messages.no_conversations_body')} className="border-none" />
          ) : (
            <ul className="flex flex-col gap-0.5">
              {list.map((c) => (
                <Row key={c.id} c={c} active={c.id === activeId} />
              ))}
            </ul>
          )}
          {tab === 'support' && inbox.hasNextPage && (
            <Button variant="ghost" className="w-full" onClick={() => inbox.fetchNextPage()}>
              {t('common.load_more')}
            </Button>
          )}
        </div>
      </aside>
      <div className={cn('min-h-0', !activeId && 'hidden lg:block')}>
        {activeId ? (
          <Thread key={activeId} id={activeId} />
        ) : (
          <div className="grid grid-cols-1 h-full place-items-center p-6">
            <EmptyState icon={MessageCircle} title={t('messages.pick')} className="border-none" />
          </div>
        )}
      </div>
    </div>
  )
}
