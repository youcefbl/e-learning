import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Info, Receipt } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { FormAlert } from '@/components/common/FormAlert'
import { PageHeader } from '@/components/common/PageHeader'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { del, get, post } from '@/lib/api'
import { formatDate, formatMoney, isolate } from '@/lib/format'
import type { PlanInfo } from '@/lib/types'
import { cn } from '@/lib/utils'
import { openExternal } from '@/native/external'

interface MySubscription {
  subscription: { id: number; plan: PlanInfo; status: string; is_current: boolean; paid_until: string | null; days_left: number | null } | null
  payments: { id: number; amount: number; method: string; period_start: string; period_end: string; paid_at: string; refunded: boolean; receipt_number: string; receipt_url: string | null }[]
  open_request: { id: number; plan: PlanInfo; created_at: string } | null
  payment: { online: boolean }
}

export default function Subscription() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const mine = useQuery({ queryKey: ['my-subscription'], queryFn: () => get<MySubscription>('/my/subscription') })
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => get<{ data: PlanInfo[]; payment_instructions: string | null }>('/plans') })
  const [instructions, setInstructions] = useState<string | null>(null)

  const request = useMutation({
    mutationFn: (planId: number) => post<{ next_step: { type: string; message?: string } }>('/subscription-requests', { plan_id: planId }),
    onSuccess: (res) => {
      setInstructions(res.next_step.message ?? null)
      void qc.invalidateQueries({ queryKey: ['my-subscription'] })
      void qc.invalidateQueries({ queryKey: ['home'] })
    },
  })
  const cancel = useMutation({
    mutationFn: (id: number) => del(`/subscription-requests/${id}`),
    onSuccess: () => {
      setInstructions(null)
      void qc.invalidateQueries({ queryKey: ['my-subscription'] })
    },
  })

  if (mine.isPending || plans.isPending) return <ListSkeleton rows={3} />
  if (mine.isError || plans.isError) return <ErrorState onRetry={() => (mine.refetch(), plans.refetch())} />

  const s = mine.data.subscription
  const open = mine.data.open_request

  return (
    <>
      <PageHeader title={t('subscription.title')} description={t('subscription.intro')} />

      <div className="flex flex-col gap-8">
        <section aria-labelledby="h-current" className="rounded-lg border bg-card p-5">
          <h2 id="h-current" className="mb-3 font-semibold">
            {t('subscription.current')}
          </h2>
          {s && s.is_current ? (
            <div className="flex flex-col gap-1">
              <p className="text-lg font-semibold"><bdi>{s.plan.name}</bdi></p>
              <p>{t('subscription.paid_until', { date: formatDate(s.paid_until!) })}</p>
              {s.status === 'cancelled' && <p className="text-sm text-muted-foreground">{t('subscription.not_renewing')}</p>}
              {s.days_left !== null && s.days_left <= 7 && <p className="text-sm font-medium text-warning">{t('subscription.days_left', { count: s.days_left })}</p>}
            </div>
          ) : (
            <p className="text-muted-foreground">{s?.status === 'expired' ? t('subscription.expired_on', { date: formatDate(s.paid_until!) }) : t('home.no_subscription')}</p>
          )}
        </section>

        {(instructions || open) && (
          <FormAlert tone="success">
            <strong className="block">{t('subscription.request_sent', { plan: isolate(open?.plan.name) })}</strong>
            {instructions ?? t('subscription.pay_at_office')}
            {open && (
              <button type="button" className="mt-2 block min-h-11 font-medium underline" onClick={() => cancel.mutate(open.id)} disabled={cancel.isPending}>
                {t('subscription.cancel_request')}
              </button>
            )}
          </FormAlert>
        )}

        <section aria-labelledby="h-plans">
          <h2 id="h-plans" className="mb-4 text-lg font-semibold">
            {s?.is_current ? t('subscription.renew_or_change') : t('subscription.choose_plan')}
          </h2>
          <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            {plans.data.data.map((p) => {
              const requested = open?.plan.id === p.id
              return (
                <li key={p.id} className={cn('flex flex-col gap-4 rounded-lg border bg-card p-5', requested && 'border-primary ring-1 ring-primary')}>
                  <div>
                    <h3 className="text-lg font-semibold"><bdi>{p.name}</bdi></h3>
                    {p.description && <p className="mt-1 text-sm text-muted-foreground">{p.description}</p>}
                  </div>
                  <p>
                    <span className="text-2xl font-bold">{formatMoney(p.price)}</span>{' '}
                    <span className="text-muted-foreground">/ {t('subscription.months', { count: p.duration_months })}</span>
                  </p>
                  {p.duration_months > 1 && <p className="text-sm text-muted-foreground">{t('subscription.per_month', { price: formatMoney(p.monthly_price) })}</p>}
                  <ul className="flex flex-col gap-2 text-sm">
                    <li className="flex gap-2">
                      <Check aria-hidden className="size-4 shrink-0 text-primary" />
                      {p.scope === 'all' ? t('subscription.all_courses') : t('subscription.some_courses', { count: p.courses.length })}
                    </li>
                    <li className="flex gap-2">
                      <Check aria-hidden className="size-4 shrink-0 text-primary" />
                      {t('subscription.live_included')}
                    </li>
                  </ul>
                  <Button className="mt-auto" variant={requested ? 'outline' : 'default'} onClick={() => request.mutate(p.id)} disabled={request.isPending || requested}>
                    {request.isPending && request.variables === p.id && <Spinner />}
                    {requested ? <Badge className="bg-primary-soft text-primary">{t('subscription.requested')}</Badge> : t('subscription.choose')}
                  </Button>
                </li>
              )
            })}
          </ul>
          <p className="mt-4 flex items-start gap-2 text-sm text-muted-foreground">
            <Info aria-hidden className="mt-0.5 size-4 shrink-0" />
            {plans.data?.payment_instructions ? (
              <span dir="auto" className="whitespace-pre-line text-foreground">{plans.data.payment_instructions}</span>
            ) : (
              t('subscription.how_to_pay')
            )}
          </p>
        </section>

        {mine.data.payments.length > 0 && (
          <section aria-labelledby="h-payments" className="rounded-lg border bg-card p-5">
            <h2 id="h-payments" className="mb-3 font-semibold">
              {t('subscription.payments')}
            </h2>
            <ul className="divide-y">
              {mine.data.payments.map((p) => (
                <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                  <div>
                    <p className="font-medium">{formatMoney(p.amount)}</p>
                    <p className="text-sm text-muted-foreground">
                      {formatDate(p.period_start)} – {formatDate(p.period_end)}
                    </p>
                  </div>
                  <div className="flex items-center gap-2 text-sm text-muted-foreground">
                    {t(`subscription.method.${p.method}`)}
                    {p.refunded && <Badge className="bg-destructive-soft text-destructive">{t('subscription.refunded')}</Badge>}
                    {p.receipt_url && (
                      <Button variant="ghost" size="sm" onClick={() => openExternal(p.receipt_url!)} aria-label={t('subscription.receipt_n', { n: p.receipt_number })}>
                        <Receipt aria-hidden />
                        {t('subscription.receipt')}
                      </Button>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          </section>
        )}
      </div>
    </>
  )
}
