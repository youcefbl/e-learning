import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeft, CalendarClock, RefreshCw, Users, XCircle } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { toast } from 'sonner'
import { formatSlot, JoinButton, liveState, PROVIDER_NAME } from '@/components/live/LiveClassCard'
import { FormAlert } from '@/components/common/FormAlert'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { useNow } from '@/hooks/use-now'
import { ApiError, get, post } from '@/lib/api'
import type { LiveClassItem } from '@/lib/types'
import { isolate } from '@/lib/format'
import NotFound from '@/pages/NotFound'

interface Attendance {
  students: { id: number; name: string; clicked_join: boolean; minutes: number }[]
  unmatched: { name: string | null; minutes: number }[]
  synced_at: string | null
}

function AttendanceList({ id }: { id: number }) {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['attendance', id], queryFn: () => get<Attendance>(`/teacher/live-classes/${id}/attendance`) })
  if (q.isPending) return <ListSkeleton rows={2} />
  if (q.isError) return <ErrorState onRetry={() => q.refetch()} />
  return (
    <section aria-labelledby="h-att" className="rounded-lg border bg-card p-5">
      <h2 id="h-att" className="mb-1 flex items-center gap-2 font-semibold">
        <Users aria-hidden className="size-5" /> {t('live.attendance')}
      </h2>
      <p className="mb-3 text-sm text-muted-foreground">{q.data.synced_at ? t('live.attendance_synced') : t('live.attendance_pending')}</p>
      <ul className="divide-y">
        {q.data.students.map((s) => (
          <li key={s.id} className="flex items-center justify-between gap-3 py-2">
            <span><bdi>{s.name}</bdi></span>
            <span className="text-sm text-muted-foreground">
              {s.minutes > 0 ? t('live.minutes_present', { count: s.minutes }) : s.clicked_join ? t('live.clicked_join') : t('live.absent')}
            </span>
          </li>
        ))}
      </ul>
    </section>
  )
}

export default function LiveDetail() {
  const { t } = useTranslation()
  const { id } = useParams()
  const qc = useQueryClient()
  const now = useNow()
  const [cancelOpen, setCancelOpen] = useState(false)
  const [reason, setReason] = useState('')
  const q = useQuery({ queryKey: ['live-class', id], queryFn: () => get<LiveClassItem>(`/live-classes/${id}`), refetchInterval: (query) => (query.state.data?.state === 'pending_link' ? 5_000 : 60_000) })

  const refresh = () => {
    void qc.invalidateQueries({ queryKey: ['live-class', id] })
    void qc.invalidateQueries({ queryKey: ['live'] })
  }
  const cancel = useMutation({
    mutationFn: () => post(`/teacher/live-classes/${id}/cancel`, { reason: reason || null }),
    onSuccess: () => {
      setCancelOpen(false)
      toast.success(t('live.cancelled_done'))
      refresh()
    },
  })
  const retry = useMutation({ mutationFn: () => post(`/teacher/live-classes/${id}/retry`), onSuccess: refresh })

  if (q.isPending) return <ListSkeleton rows={3} />
  if (q.error instanceof ApiError && q.error.status === 404) return <NotFound />
  if (q.isError) return <ErrorState onRetry={() => q.refetch()} />

  const c = q.data
  const state = liveState(c, now)

  return (
    <div className="flex max-w-3xl flex-col gap-6">
      <Link to="/live" className="inline-flex min-h-11 min-w-11 w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('nav.live')}
      </Link>
      <header className="flex flex-col gap-2">
        <p className="text-sm text-muted-foreground">
          <bdi>{c.course?.title}</bdi> · <bdi>{c.group?.name}</bdi> · {PROVIDER_NAME[c.provider]}
        </p>
        <h1 className="text-2xl font-semibold"><bdi>{c.title}</bdi></h1>
        <p className="flex items-center gap-2">
          <CalendarClock aria-hidden className="size-5 text-muted-foreground" />
          <time dateTime={c.starts_at}>{formatSlot(c)}</time>
        </p>
        {c.teacher && <p className="text-muted-foreground">{t('live.with_teacher', { name: isolate(c.teacher.name) })}</p>}
      </header>

      {state === 'cancelled' && <FormAlert>{c.cancel_reason ? t('live.cancelled_because', { reason: isolate(c.cancel_reason) }) : t('live.state.cancelled')}</FormAlert>}
      {state === 'pending_link' && <FormAlert tone="success">{t('live.preparing_link')}</FormAlert>}
      {c.is_teacher && c.sync?.state === 'failed' && (
        <div role="alert" className="flex flex-col gap-3 rounded-md bg-destructive-soft p-4 text-destructive">
          <p className="flex items-center gap-2 font-medium">
            <AlertTriangle aria-hidden className="size-5" /> {t('live.sync_failed')}
          </p>
          <p className="text-sm">{c.sync.error}</p>
          <Button variant="outline" className="w-fit" onClick={() => retry.mutate()} disabled={retry.isPending}>
            <RefreshCw aria-hidden /> {t('common.retry')}
          </Button>
        </div>
      )}

      {!['ended', 'cancelled', 'failed'].includes(state) && (
        <div className="flex flex-col gap-2 rounded-lg border bg-card p-5">
          <JoinButton c={c} size="lg" className="w-full sm:w-fit" />
          <p className="text-sm text-muted-foreground">{t('live.join_help')}</p>
        </div>
      )}

      {c.description && <p dir="auto" className="whitespace-pre-line">{c.description}</p>}

      {c.is_teacher && (
        <>
          {!['ended', 'cancelled'].includes(state) && (
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" className="text-destructive" onClick={() => setCancelOpen(true)}>
                <XCircle aria-hidden /> {t('live.cancel_class')}
              </Button>
            </div>
          )}
          {state === 'ended' && <AttendanceList id={c.id} />}
        </>
      )}

      <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('live.cancel_class')}</DialogTitle>
            <DialogDescription>{t('live.cancel_help')}</DialogDescription>
          </DialogHeader>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="reason">{t('live.cancel_reason')}</Label>
            <textarea id="reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} className="w-full rounded-md border border-input bg-card px-3 py-2 text-base" maxLength={500} />
          </div>
          <DialogFooter>
            <Button variant="ghost" onClick={() => setCancelOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button variant="destructive" onClick={() => cancel.mutate()} disabled={cancel.isPending}>
              {t('live.confirm_cancel')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
