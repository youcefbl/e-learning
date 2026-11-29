import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeft, CalendarClock } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import { formatSlot, PROVIDER_NAME } from '@/components/live/LiveClassCard'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, get, patch, post } from '@/lib/api'
import type { LiveClassItem } from '@/lib/types'
import { cn } from '@/lib/utils'
import NotFound from '@/pages/NotFound'

interface Options {
  groups: { id: number; name: string; course: string; students: number }[]
  accounts: { id: number; label: string; provider: 'zoom' | 'google' | 'fake'; capacity: number; status: string; is_default: boolean }[]
  timezone: string
}

const select = 'h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base'
const DURATIONS = [30, 45, 60, 90, 120, 180]
const pad = (n: number) => String(n).padStart(2, '0')
const localDate = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const localTime = (d: Date) => `${pad(d.getHours())}:${pad(d.getMinutes())}`

/** The date and time inputs are in the teacher's device time zone; the API receives UTC. Null when incomplete. */
function toDate(date: string, time: string): Date | null {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^\d{2}:\d{2}/.test(time)) return null
  const d = new Date(`${date}T${time}`)
  return Number.isNaN(d.getTime()) ? null : d
}

/** Schedules a class (/live/new) or changes one (/live/:id/edit). */
export default function ScheduleLive() {
  const { id } = useParams()
  const existing = useQuery({ queryKey: ['live-class', id], queryFn: () => get<LiveClassItem>(`/live-classes/${id}`), enabled: !!id })
  if (!id) return <ScheduleForm />
  if (existing.isPending) return <ListSkeleton rows={3} />
  if (existing.error instanceof ApiError && existing.error.status === 404) return <NotFound />
  if (existing.isError) return <ErrorState onRetry={() => existing.refetch()} />
  if (!existing.data.is_teacher) return <NotFound />
  return <ScheduleForm current={existing.data} />
}

function ScheduleForm({ current }: { current?: LiveClassItem }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const editing = !!current
  const opts = useQuery({ queryKey: ['live-options'], queryFn: () => get<Options>('/teacher/live-options'), enabled: !editing })
  const [groupId, setGroupId] = useState<number | null>(null)
  const [accountId, setAccountId] = useState<number | null>(null)
  const start = current ? new Date(current.starts_at) : new Date(Date.now() + 86400000)
  const [date, setDate] = useState(localDate(start))
  const [time, setTime] = useState(current ? localTime(start) : '14:00')
  const [duration, setDuration] = useState(current?.duration_minutes ?? 60)
  const [missing, setMissing] = useState<{ date?: string; time?: string }>({})

  const save = useMutation({
    mutationFn: (body: object) =>
      editing
        ? patch<LiveClassItem | { data: LiveClassItem }>(`/teacher/live-classes/${current!.id}`, body).then((r) => ({ data: 'data' in r ? r.data : r, warnings: [] as string[] }))
        : post<{ data: LiveClassItem; warnings: string[] }>('/teacher/live-classes', body),
    onSuccess: (res) => {
      res.warnings.forEach((w) => toast.warning(w, { duration: 10_000 }))
      toast.success(editing ? t('live.updated') : t('live.scheduled'))
      void qc.invalidateQueries({ queryKey: ['live'] })
      void qc.invalidateQueries({ queryKey: ['live-class'] })
      navigate(`/live/${res.data.id}`, { replace: true })
    },
  })
  const error = save.error instanceof ApiError ? save.error : null

  if (!editing && opts.isPending) return <ListSkeleton rows={3} />
  if (!editing && opts.isError) return <ErrorState onRetry={() => opts.refetch()} />
  const groups = opts.data?.groups ?? []
  const accounts = opts.data?.accounts ?? []
  if (!editing && groups.length === 0) return <EmptyState title={t('live.no_groups')} body={t('live.no_groups_body')} />

  const group = groups.find((g) => g.id === (groupId ?? groups[0]?.id))
  const account = accounts.find((a) => a.id === (accountId ?? accounts.find((x) => x.is_default)?.id ?? accounts[0]?.id))
  const tooMany = account && group && group.students + 1 > account.capacity
  const startsAt = toDate(date, time)
  const durations = DURATIONS.includes(duration) ? DURATIONS : [...DURATIONS, duration].sort((a, b) => a - b)
  const tz = Intl.DateTimeFormat().resolvedOptions().timeZone

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const form = e.currentTarget
    const d = new FormData(form)
    // Check the date and time before turning them into UTC.
    const problems = { date: /^\d{4}-\d{2}-\d{2}$/.test(date) ? undefined : t('live.date_required'), time: /^\d{2}:\d{2}/.test(time) ? undefined : t('live.time_required') }
    setMissing(problems)
    if (problems.date || problems.time || !startsAt) {
      form.querySelector<HTMLInputElement>(problems.date ? 'input[name=date]' : 'input[name=time]')?.focus()
      return
    }
    const body = {
      title: d.get('title'),
      description: d.get('description') || null,
      starts_at: startsAt.toISOString(),
      duration_minutes: duration,
    }
    save.mutate(editing ? body : { ...body, class_group_id: group!.id, hosting_account_id: account?.id ?? null })
  }

  const back = editing ? `/live/${current.id}` : '/live'
  return (
    <>
      <Link to={back} className="mb-2 inline-flex min-h-11 min-w-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {editing ? <bdi>{current.title}</bdi> : t('nav.live')}
      </Link>
      <PageHeader title={editing ? t('live.edit_class') : t('live.schedule')} description={editing ? t('live.edit_intro') : t('live.schedule_intro')} />
      <form onSubmit={onSubmit} className="flex max-w-2xl min-w-0 flex-col gap-5" noValidate>
        {error && Object.keys(error.fields).length === 0 && <FormAlert>{error.message}</FormAlert>}
        {editing ? (
          <p className="text-sm text-muted-foreground">
            <bdi>{current.course?.title}</bdi> · <bdi>{current.group?.name}</bdi> · {PROVIDER_NAME[current.provider]}
          </p>
        ) : (
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="group">{t('live.group')}</Label>
            <select id="group" className={select} value={group!.id} onChange={(e) => setGroupId(Number(e.target.value))}>
              {groups.map((g) => (
                <option key={g.id} value={g.id}>
                  {`⁨${g.course}⁩ — ⁨${g.name}⁩`} ({t('live.students_count', { count: g.students })})
                </option>
              ))}
            </select>
          </div>
        )}
        <Field label={t('live.title')} name="title" required maxLength={160} defaultValue={current?.title} error={error?.field('title')} />
        <div className="grid grid-cols-1 min-w-0 gap-4 sm:grid-cols-3">
          <Field label={t('live.date')} name="date" type="date" required value={date} onChange={(e) => setDate(e.target.value)} error={missing.date ?? error?.field('starts_at')} className="min-w-0" />
          <Field label={t('live.time')} name="time" type="time" required value={time} onChange={(e) => setTime(e.target.value)} step={300} error={missing.time} className="min-w-0" />
          <div className="flex min-w-0 flex-col gap-1.5">
            <Label htmlFor="duration">{t('live.duration')}</Label>
            <select id="duration" name="duration" className={select} value={duration} onChange={(e) => setDuration(Number(e.target.value))}>
              {durations.map((m) => (
                <option key={m} value={m}>
                  {t('units.minutes', { count: m })}
                </option>
              ))}
            </select>
          </div>
        </div>
        {startsAt && (
          <p role="status" className="flex items-start gap-2 rounded-md bg-muted p-3 text-sm">
            <CalendarClock aria-hidden className="mt-0.5 size-4 shrink-0" />
            <span>{t('live.slot_preview', { slot: formatSlot({ starts_at: startsAt.toISOString(), ends_at: new Date(startsAt.getTime() + duration * 60_000).toISOString() }) })}</span>
          </p>
        )}
        <p className="-mt-3 text-sm text-muted-foreground">{t('live.timezone_note', { tz })}</p>
        {!editing && (
          <fieldset className="flex min-w-0 flex-col gap-2">
            <legend className="mb-1.5 text-sm font-medium">{t('live.account')}</legend>
            {accounts.length === 0 ? (
              <FormAlert>{t('live.no_accounts')}</FormAlert>
            ) : (
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                {accounts.map((a) => (
                  <label
                    key={a.id}
                    className={cn('flex min-h-14 cursor-pointer items-center gap-3 rounded-md border bg-card p-3', account?.id === a.id && 'border-primary ring-1 ring-primary', a.status === 'error' && 'opacity-60')}
                  >
                    <input type="radio" name="account" className="size-6 accent-[var(--primary)]" checked={account?.id === a.id} onChange={() => setAccountId(a.id)} disabled={a.status === 'error'} />
                    <span className="flex flex-col">
                      <span className="font-medium">{a.label}</span>
                      <span className="text-sm text-muted-foreground">
                        {PROVIDER_NAME[a.provider]} · {t('live.capacity', { count: a.capacity })}
                        {a.status === 'error' && ` · ${t('live.account_error')}`}
                      </span>
                    </span>
                  </label>
                ))}
              </div>
            )}
            {tooMany && (
              <p role="status" className="flex items-start gap-2 text-sm text-warning">
                <AlertTriangle aria-hidden className="mt-0.5 size-4 shrink-0" />
                {t('live.capacity_warning', { students: group!.students, capacity: account!.capacity })}
              </p>
            )}
          </fieldset>
        )}
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="description">{t('live.description')}</Label>
          <textarea id="description" name="description" rows={3} maxLength={2000} defaultValue={current?.description ?? ''} className="w-full rounded-md border border-input bg-card px-3 py-2 text-base" />
        </div>
        {editing && <p className="text-sm text-muted-foreground">{t('live.edit_notice')}</p>}
        <div>
          <Button type="submit" size="lg" disabled={save.isPending || (!editing && accounts.length === 0)}>
            {save.isPending && <Spinner />}
            {editing ? t('common.save') : t('live.schedule')}
          </Button>
        </div>
      </form>
    </>
  )
}
