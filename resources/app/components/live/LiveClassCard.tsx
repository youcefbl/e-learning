import { useMutation } from '@tanstack/react-query'
import { CalendarClock, Video } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useNow } from '@/hooks/use-now'
import { ApiError, post } from '@/lib/api'
import { formatRelative } from '@/lib/format'
import i18n from '@/lib/i18n'
import type { LiveClassItem, LiveState } from '@/lib/types'
import { cn } from '@/lib/utils'
import { openExternal } from '@/native/external'

const STATE_CLASS: Record<LiveState, string> = {
  pending_link: 'bg-warning-soft text-warning',
  upcoming: 'bg-primary-soft text-primary',
  open: 'bg-success-soft text-success',
  live: 'bg-highlight-soft text-highlight',
  ended: 'bg-muted text-muted-foreground',
  cancelled: 'bg-muted text-muted-foreground line-through',
  failed: 'bg-destructive-soft text-destructive',
}

export const PROVIDER_NAME = { zoom: 'Zoom', google: 'Google Meet', fake: 'Test' } as const

const tag = () => (i18n.resolvedLanguage === 'ar' ? 'ar-DZ-u-nu-latn' : i18n.resolvedLanguage === 'fr' ? 'fr-DZ' : 'en-GB')

/** Day and time in the viewer's own time zone, e.g. "Sat 12 Dec · 14:00–15:00". */
export function formatSlot(c: Pick<LiveClassItem, 'starts_at' | 'ends_at'>) {
  const s = new Date(c.starts_at)
  const e = new Date(c.ends_at)
  const day = new Intl.DateTimeFormat(tag(), { weekday: 'short', day: 'numeric', month: 'short' }).format(s)
  const time = new Intl.DateTimeFormat(tag(), { hour: '2-digit', minute: '2-digit' })
  return `${day} · ${time.format(s)}–${time.format(e)}`
}

/** The state may change while the page is open (upcoming → open → live → ended). */
export function liveState(c: LiveClassItem, now: number): LiveState {
  if (['cancelled', 'failed', 'pending_link'].includes(c.state)) return c.state
  const start = Date.parse(c.starts_at)
  const end = Date.parse(c.ends_at)
  if (now >= end) return 'ended'
  if (now >= start) return 'live'
  if (now >= Date.parse(c.opens_at)) return 'open'
  return 'upcoming'
}

export function JoinButton({ c, className, size }: { c: LiveClassItem; className?: string; size?: 'default' | 'lg' }) {
  const { t } = useTranslation()
  const now = useNow(15_000)
  const state = liveState(c, now)
  const canJoin = (state === 'open' || state === 'live' || (state === 'ended' && now < Date.parse(c.ends_at) + 15 * 60_000)) && c.state !== 'pending_link'
  const join = useMutation({
    mutationFn: () => post<{ url: string }>(`/live-classes/${c.id}/join`),
    // Join links open outside the app: the Zoom/Meet app or the system browser.
    onSuccess: (res) => void openExternal(res.url),
    onError: (e) => toast.error(e instanceof ApiError ? e.message : t('errors.generic')),
  })

  if (c.access && state !== 'cancelled' && state !== 'ended')
    return c.access === 'not_in_group' ? (
      <Button className={className} size={size} variant="outline" disabled>
        {t('live.access.not_in_group')}
      </Button>
    ) : (
      <Button className={className} size={size} variant="outline" asChild>
        <Link to="/subscription">{t(`live.access.${c.access}`)}</Link>
      </Button>
    )
  if (!canJoin)
    return (
      <Button className={className} size={size} variant="outline" disabled>
        {state === 'upcoming' ? t('live.opens', { when: formatRelative(c.opens_at) }) : t(`live.state.${state}`)}
      </Button>
    )
  return (
    <Button className={className} size={size} onClick={() => join.mutate()} disabled={join.isPending}>
      {join.isPending ? <Spinner /> : <Video aria-hidden />}
      {c.is_teacher ? t('live.start') : t('live.join')}
    </Button>
  )
}

export function LiveClassCard({ c, compact = false }: { c: LiveClassItem; compact?: boolean }) {
  const { t } = useTranslation()
  const now = useNow()
  const state = liveState(c, now)
  return (
    <article className={cn('relative flex flex-col gap-3 rounded-lg border bg-card p-4', state === 'live' && 'border-highlight')}>
      <div className="flex flex-wrap items-center gap-2">
        <Badge className={STATE_CLASS[state]}>
          {state === 'live' && <span aria-hidden className="size-2 animate-pulse rounded-full bg-highlight" />}
          {t(`live.state.${state}`)}
        </Badge>
        <span className="text-sm text-muted-foreground">{PROVIDER_NAME[c.provider]}</span>
      </div>
      <div>
        <h3 className="font-semibold">
          <Link to={`/live/${c.id}`} className="after:absolute after:inset-0">
            <bdi>{c.title}</bdi>
          </Link>
        </h3>
        <p className="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground">
          <CalendarClock aria-hidden className="size-4" />
          <time dateTime={c.starts_at}>{formatSlot(c)}</time>
        </p>
        {!compact && c.course && (
          <p className="mt-1 text-sm text-muted-foreground">
            <bdi>{c.course.title}</bdi> · <bdi>{c.group?.name}</bdi>
          </p>
        )}
      </div>
      {state !== 'ended' && state !== 'cancelled' && (
        <div className="relative z-10">
          <JoinButton c={c} className="w-full sm:w-auto" />
        </div>
      )}
    </article>
  )
}
