import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertCircle, ArrowLeft, CheckCheck, Clock, MoreVertical, RotateCw, SendHorizontal, WifiOff } from 'lucide-react'
import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { UserAvatar } from '@/components/common/UserAvatar'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { del, get, patch, post } from '@/lib/api'
import { useAppConfig } from '@/lib/app-config'
import { hasRole, useAuth } from '@/lib/auth'
import { connectEcho, useConnectionState } from '@/lib/echo'
import i18n from '@/lib/i18n'
import type { ChatMessage, ConversationItem } from '@/lib/types'
import { cn } from '@/lib/utils'
import { uuid } from '@/lib/uuid'

type Page = { data: ChatMessage[]; has_more: boolean }

const timeFmt = () => new Intl.DateTimeFormat(i18n.resolvedLanguage === 'ar' ? 'ar-DZ-u-nu-latn' : i18n.resolvedLanguage ?? 'fr', { hour: '2-digit', minute: '2-digit' })
const dayFmt = () => new Intl.DateTimeFormat(i18n.resolvedLanguage === 'ar' ? 'ar-DZ-u-nu-latn' : i18n.resolvedLanguage ?? 'fr', { weekday: 'long', day: 'numeric', month: 'long' })

export default function Thread({ id }: { id: number }) {
  const { t } = useTranslation()
  const { user } = useAuth()
  const qc = useQueryClient()
  const config = useAppConfig()
  const connection = useConnectionState()
  const listRef = useRef<HTMLDivElement>(null)
  const atBottom = useRef(true)
  const [text, setText] = useState('')
  const [editing, setEditing] = useState<ChatMessage | null>(null)

  const conv = useQuery({ queryKey: ['conversation', id], queryFn: () => get<ConversationItem>(`/conversations/${id}`) })
  const key = ['messages', id]
  const pages = useInfiniteQuery({
    queryKey: key,
    queryFn: ({ pageParam }) => get<Page>(`/conversations/${id}/messages`, pageParam ? { before: pageParam } : {}),
    initialPageParam: 0,
    // Pages go back in time: the next page is older than the first message of the last page loaded.
    getNextPageParam: (last) => (last.has_more ? last.data[0]?.id : undefined),
  })

  // Oldest first for display.
  const messages = (pages.data?.pages ?? []).slice().reverse().flatMap((p) => p.data)

  const upsert = useCallback(
    (m: ChatMessage) => {
      qc.setQueryData<{ pages: Page[]; pageParams: unknown[] }>(key, (old) => {
        if (!old) return old
        const pagesCopy = old.pages.map((p) => ({ ...p, data: [...p.data] }))
        for (const p of pagesCopy) {
          const i = p.data.findIndex((x) => x.id === m.id || (x.client_uuid === m.client_uuid && x.pending))
          if (i >= 0) {
            p.data[i] = m
            return { ...old, pages: pagesCopy }
          }
        }
        pagesCopy[0].data.push(m)
        return { ...old, pages: pagesCopy }
      })
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [qc, id],
  )

  const markRead = useCallback(
    (lastId: number) => {
      if (lastId > 0) void post(`/conversations/${id}/read`, { message_id: lastId }).then(() => qc.invalidateQueries({ queryKey: ['badges'] }))
      qc.setQueryData<{ data: ConversationItem[] }>(['conversations'], (old) => (old ? { data: old.data.map((c) => (c.id === id ? { ...c, unread: 0 } : c)) } : old))
    },
    [id, qc],
  )

  // Real-time. Members receive messages on their own channel (the server picks the members at
  // send time, so leaving a group stops delivery); office staff follow the conversation channel.
  const moderator = !!user && (hasRole(user, 'admin') || hasRole(user, 'staff'))
  useEffect(() => {
    if (!config.data?.realtime.key || !user) return
    const echo = connectEcho(config.data.realtime)
    const onSent = (e: { message: ChatMessage }) => {
      if (e.message.conversation_id !== id) return
      upsert(e.message)
      if (document.visibilityState === 'visible' && atBottom.current) markRead(e.message.id)
      void qc.invalidateQueries({ queryKey: ['conversations'] })
    }
    const onChanged = (e: { message: ChatMessage }) => e.message.conversation_id === id && upsert(e.message)

    // Shared with the badges hook: stop only these listeners, never leave the channel.
    const own = echo.private(`App.Models.User.${user.id}`)
    own.listen('.message.sent', onSent).listen('.message.changed', onChanged)
    const watched = moderator ? echo.private(`conversation.${id}`) : null
    watched?.listen('.message.sent', onSent).listen('.message.changed', onChanged)

    return () => {
      own.stopListening('.message.sent', onSent).stopListening('.message.changed', onChanged)
      if (watched) echo.leave(`conversation.${id}`)
    }
  }, [id, config.data, upsert, markRead, qc, user, moderator])

  useEffect(() => {
    if (connection === 'connected') void pages.refetch()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [connection])

  const lastId = messages.filter((m) => m.id > 0).at(-1)?.id ?? 0
  useEffect(() => {
    if (lastId) markRead(lastId)
  }, [lastId, markRead])

  // Stay at the bottom when new messages arrive (unless the user scrolled up).
  useLayoutEffect(() => {
    const el = listRef.current
    if (el && atBottom.current) el.scrollTop = el.scrollHeight
  }, [messages.length])

  const send = async (body: string, clientUuid = uuid()) => {
    const optimistic: ChatMessage = {
      id: -Date.now(), conversation_id: id, client_uuid: clientUuid, body, deleted: false, edited: false, attachment: null,
      user: user ? { id: user.id, name: user.name, avatar_url: user.avatar_url, role: user.roles[0] ?? null } : null,
      created_at: new Date().toISOString(), pending: 'sending',
    }
    upsert(optimistic)
    atBottom.current = true
    try {
      upsert(await post<ChatMessage>(`/conversations/${id}/messages`, { client_uuid: clientUuid, body }))
      void qc.invalidateQueries({ queryKey: ['conversations'] })
    } catch {
      upsert({ ...optimistic, pending: 'failed' })
    }
  }

  const submit = async (e?: FormEvent) => {
    e?.preventDefault()
    const body = text.trim()
    if (!body) return
    setText('')
    if (editing) {
      const m = editing
      setEditing(null)
      try {
        upsert(await patch<ChatMessage>(`/messages/${m.id}`, { body }))
      } catch {
        toast.error(t('messages.edit_failed'))
      }
      return
    }
    void send(body)
  }

  const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault()
      void submit()
    }
  }

  if (pages.isPending || conv.isPending) return <div className="p-4"><ListSkeleton rows={4} /></div>
  if (pages.isError || conv.isError) return <div className="p-4"><ErrorState onRetry={() => pages.refetch()} /></div>

  const c = conv.data
  let lastDay = ''

  return (
    <section aria-label={c.title ?? ''} className="flex h-full min-h-0 flex-col">
      <h1 className="sr-only lg:hidden">{t('nav.messages')}</h1>
      <header className="flex items-center gap-2 border-b px-2 py-2">
        <Button asChild variant="ghost" size="icon" className="lg:hidden" aria-label={t('messages.back')}>
          <Link to="/messages">
            <ArrowLeft aria-hidden className="rtl:-scale-x-100" />
          </Link>
        </Button>
        <div className="min-w-0 flex-1 px-2">
          <h2 className="truncate font-semibold"><bdi>{c.title}</bdi></h2>
          {c.subtitle && <p className="truncate text-sm text-muted-foreground"><bdi>{c.subtitle}</bdi></p>}
        </div>
        {c.type === 'support' && c.can_moderate && (
          <Button
            variant="outline"
            onClick={async () => {
              await patch(`/conversations/${id}`, { status: c.status === 'open' ? 'resolved' : 'open' })
              void qc.invalidateQueries({ queryKey: ['conversation', id] })
              void qc.invalidateQueries({ queryKey: ['support-inbox'] })
            }}
          >
            {c.status === 'open' ? t('messages.mark_resolved') : t('messages.reopen')}
          </Button>
        )}
      </header>

      {connection !== 'connected' && config.data?.realtime.key && (
        <p role="status" className="flex items-center gap-2 bg-warning-soft px-4 py-2 text-sm text-warning">
          <WifiOff aria-hidden className="size-4" /> {t('messages.reconnecting')}
        </p>
      )}

      <div
        ref={listRef}
        className="min-h-0 flex-1 overflow-y-auto px-3 py-4"
        onScroll={(e) => {
          const el = e.currentTarget
          atBottom.current = el.scrollHeight - el.scrollTop - el.clientHeight < 80
        }}
      >
        {pages.hasNextPage && (
          <div className="mb-4 flex justify-center">
            <Button variant="outline" size="sm" className="min-h-11" onClick={() => { atBottom.current = false; void pages.fetchNextPage() }} disabled={pages.isFetchingNextPage}>
              {t('messages.load_older')}
            </Button>
          </div>
        )}
        {messages.length === 0 && <p className="py-12 text-center text-muted-foreground">{c.type === 'support' ? t('messages.support_empty') : t('messages.empty')}</p>}
        <ol className="flex flex-col gap-1.5" aria-live="polite" aria-relevant="additions">
          {messages.map((m) => {
            const mine = m.user?.id === user?.id
            const day = dayFmt().format(new Date(m.created_at))
            const showDay = day !== lastDay
            lastDay = day
            const unreadMarker = !mine && c.last_read_message_id !== undefined && m.id > 0 && m.id === messages.find((x) => x.id > (c.last_read_message_id ?? 0) && x.user?.id !== user?.id)?.id
            return (
              <li key={m.client_uuid ?? m.id} className="flex flex-col">
                {showDay && <p className="my-3 self-center rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground">{day}</p>}
                {unreadMarker && <p className="my-2 self-center text-xs font-medium text-highlight">{t('messages.new_messages')}</p>}
                <div className={cn('group flex max-w-[85%] items-end gap-2 sm:max-w-[70%]', mine ? 'self-end' : 'self-start')}>
                  {!mine && m.user && <UserAvatar user={m.user} className="size-8" />}
                  <div className={cn('rounded-lg px-3 py-2', mine ? 'bg-primary-soft' : 'border bg-card', m.deleted && 'italic text-muted-foreground')}>
                    {!mine && m.user && (
                      <p className="text-xs font-semibold text-primary">
                        <bdi>{m.user.name}</bdi>
                        {m.user.role === 'teacher' && <span className="ms-1 font-normal text-muted-foreground">· {t('messages.teacher')}</span>}
                        {m.user.role === 'staff' && <span className="ms-1 font-normal text-muted-foreground">· {t('messages.staff')}</span>}
                      </p>
                    )}
                    <p dir="auto" className="whitespace-pre-wrap break-words">{m.deleted ? t('messages.deleted') : m.body}</p>
                    <p className="mt-0.5 flex items-center justify-end gap-1 text-xs text-muted-foreground">
                      {m.edited && !m.deleted && <span>{t('messages.edited')}</span>}
                      <time dateTime={m.created_at}>{timeFmt().format(new Date(m.created_at))}</time>
                      {mine && m.pending === 'sending' && <Clock aria-label={t('messages.sending')} className="size-3.5" />}
                      {mine && !m.pending && <CheckCheck aria-label={t('messages.sent')} className="size-3.5" />}
                    </p>
                  </div>
                  {mine && m.pending === 'failed' && (
                    <Button variant="ghost" size="icon" className="shrink-0 text-destructive" aria-label={t('messages.retry')} onClick={() => void send(m.body ?? '', m.client_uuid)}>
                      <RotateCw aria-hidden />
                    </Button>
                  )}
                  {!m.deleted && !m.pending && (mine || c.can_moderate) && (
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" className="shrink-0" aria-label={t('common.more_actions')}>
                          <MoreVertical aria-hidden />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        {mine && Date.now() - Date.parse(m.created_at) < 15 * 60_000 && (
                          <DropdownMenuItem className="min-h-11" onSelect={() => { setEditing(m); setText(m.body ?? '') }}>
                            {t('messages.edit')}
                          </DropdownMenuItem>
                        )}
                        <DropdownMenuItem className="min-h-11 text-destructive" onSelect={() => void del(`/messages/${m.id}`).then(() => upsert({ ...m, deleted: true, body: null }))}>
                          {t('common.delete')}
                        </DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>
                  )}
                </div>
                {mine && m.pending === 'failed' && (
                  <p className="flex items-center gap-1 self-end text-xs text-destructive">
                    <AlertCircle aria-hidden className="size-3.5" /> {t('messages.not_sent')}
                  </p>
                )}
              </li>
            )
          })}
        </ol>
      </div>

      <form onSubmit={submit} className="flex items-end gap-2 border-t bg-card p-2">
        <label htmlFor={`compose-${id}`} className="sr-only">
          {t('messages.write')}
        </label>
        <textarea
          id={`compose-${id}`}
          rows={1}
          value={text}
          onChange={(e) => setText(e.target.value)}
          onKeyDown={onKey}
          placeholder={editing ? t('messages.editing') : t('messages.write')}
          maxLength={4000}
          className="max-h-40 min-h-11 flex-1 resize-none rounded-md border border-input bg-background px-3 py-2.5 text-base"
        />
        {editing && (
          <Button type="button" variant="ghost" onClick={() => { setEditing(null); setText('') }}>
            {t('common.cancel')}
          </Button>
        )}
        <Button type="submit" size="icon" aria-label={t('messages.send')} disabled={!text.trim()}>
          <SendHorizontal aria-hidden className="rtl:-scale-x-100" />
        </Button>
      </form>
    </section>
  )
}
