import { useMutation, useQuery } from '@tanstack/react-query'
import { AlertTriangle, ArrowLeft } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { toast } from 'sonner'
import { PROVIDER_NAME } from '@/components/live/LiveClassCard'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { ApiError, get, post } from '@/lib/api'
import type { LiveClassItem } from '@/lib/types'
import { cn } from '@/lib/utils'

interface Options {
  groups: { id: number; name: string; course: string; students: number }[]
  accounts: { id: number; label: string; provider: 'zoom' | 'google' | 'fake'; capacity: number; status: string; is_default: boolean }[]
  timezone: string
}

const select = 'h-11 w-full rounded-md border border-input bg-card px-3 text-base'

/** The date and time inputs are in the teacher's device time zone; the API receives UTC. */
function toIso(date: string, time: string) {
  return new Date(`${date}T${time}`).toISOString()
}

export default function ScheduleLive() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const opts = useQuery({ queryKey: ['live-options'], queryFn: () => get<Options>('/teacher/live-options') })
  const [groupId, setGroupId] = useState<number | null>(null)
  const [accountId, setAccountId] = useState<number | null>(null)
  const create = useMutation({
    mutationFn: (body: object) => post<{ data: LiveClassItem; warnings: string[] }>('/teacher/live-classes', body),
    onSuccess: (res) => {
      res.warnings.forEach((w) => toast.warning(w, { duration: 10_000 }))
      toast.success(t('live.scheduled'))
      navigate(`/live/${res.data.id}`, { replace: true })
    },
  })
  const error = create.error instanceof ApiError ? create.error : null

  if (opts.isPending) return <ListSkeleton rows={3} />
  if (opts.isError) return <ErrorState onRetry={() => opts.refetch()} />
  const { groups, accounts } = opts.data
  if (groups.length === 0) return <EmptyState title={t('live.no_groups')} body={t('live.no_groups_body')} />

  const group = groups.find((g) => g.id === (groupId ?? groups[0].id))!
  const account = accounts.find((a) => a.id === (accountId ?? accounts.find((x) => x.is_default)?.id ?? accounts[0]?.id))
  const tooMany = account && group.students + 1 > account.capacity

  const today = new Date()
  const defaultDate = new Date(today.getTime() + 86400000).toISOString().slice(0, 10)

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const d = new FormData(e.currentTarget)
    create.mutate({
      class_group_id: group.id,
      title: d.get('title'),
      description: d.get('description') || null,
      starts_at: toIso(String(d.get('date')), String(d.get('time'))),
      duration_minutes: Number(d.get('duration')),
      hosting_account_id: account?.id ?? null,
    })
  }

  return (
    <>
      <Link to="/live" className="mb-2 inline-flex min-h-11 min-w-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('nav.live')}
      </Link>
      <PageHeader title={t('live.schedule')} description={t('live.schedule_intro')} />
      <form onSubmit={onSubmit} className="flex max-w-2xl flex-col gap-5" noValidate>
        {error && Object.keys(error.fields).length === 0 && <FormAlert>{error.message}</FormAlert>}
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="group">{t('live.group')}</Label>
          <select id="group" className={select} value={group.id} onChange={(e) => setGroupId(Number(e.target.value))}>
            {groups.map((g) => (
              <option key={g.id} value={g.id}>
                {`\u2068${g.course}\u2069 — \u2068${g.name}\u2069`} ({t('live.students_count', { count: g.students })})
              </option>
            ))}
          </select>
        </div>
        <Field label={t('live.title')} name="title" required maxLength={160} error={error?.field('title')} />
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label={t('live.date')} name="date" type="date" required defaultValue={defaultDate} error={error?.field('starts_at')} />
          <Field label={t('live.time')} name="time" type="time" required defaultValue="14:00" step={300} />
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="duration">{t('live.duration')}</Label>
            <select id="duration" name="duration" className={select} defaultValue={60}>
              {[30, 45, 60, 90, 120, 180].map((m) => (
                <option key={m} value={m}>
                  {t('units.minutes', { count: m })}
                </option>
              ))}
            </select>
          </div>
        </div>
        <fieldset className="flex flex-col gap-2">
          <legend className="mb-1.5 text-sm font-medium">{t('live.account')}</legend>
          {accounts.length === 0 ? (
            <FormAlert>{t('live.no_accounts')}</FormAlert>
          ) : (
            <div className="grid gap-2 sm:grid-cols-2">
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
              {t('live.capacity_warning', { students: group.students, capacity: account!.capacity })}
            </p>
          )}
        </fieldset>
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="description">{t('live.description')}</Label>
          <textarea id="description" name="description" rows={3} maxLength={2000} className="w-full rounded-md border border-input bg-card px-3 py-2 text-base" />
        </div>
        <p className="text-sm text-muted-foreground">{t('live.timezone_note', { tz: Intl.DateTimeFormat().resolvedOptions().timeZone })}</p>
        <div>
          <Button type="submit" size="lg" disabled={create.isPending || accounts.length === 0}>
            {create.isPending && <Spinner />}
            {t('live.schedule')}
          </Button>
        </div>
      </form>
    </>
  )
}
