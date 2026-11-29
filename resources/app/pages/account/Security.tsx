import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Laptop, ShieldCheck, Smartphone } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { PageHeader } from '@/components/common/PageHeader'
import { ErrorState, ListSkeleton } from '@/components/common/States'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { del, get, post, put } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { formatRelative } from '@/lib/format'
import { AccountTabs } from '@/pages/account/Account'

interface Device {
  id: number
  kind: 'web' | 'app'
  name: string
  platform: 'ios' | 'android' | 'web'
  app_version: string | null
  signed_in_at: string | null
  last_used_at: string | null
  current: boolean
}

interface DevicesResponse {
  data: Device[]
  /** Students: one sign-in at a time, and a limit on new devices per 30 days. */
  one_sign_in: boolean
  device_limit: { used: number; max: number } | null
}

function PasswordCard() {
  const { t } = useTranslation()
  const form = useApiForm()
  const [done, setDone] = useState(false)

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const el = e.currentTarget
    const d = new FormData(el)
    setDone(false)
    const ok = await form.submit(() =>
      put('/me/password', {
        current_password: d.get('current_password'),
        password: d.get('password'),
        password_confirmation: d.get('password_confirmation'),
      }),
    )
    if (ok !== undefined) {
      setDone(true)
      el.reset()
    }
  }

  return (
    <form onSubmit={onSubmit} className="flex flex-col gap-4 rounded-lg border bg-card p-5" noValidate>
      <h2 className="font-semibold">{t('account.password')}</h2>
      {done && <FormAlert tone="success">{t('account.password_changed')}</FormAlert>}
      {form.formError && <FormAlert>{form.formError}</FormAlert>}
      <Field label={t('fields.current_password')} name="current_password" type="password" autoComplete="current-password" required error={form.field('current_password')} />
      <Field label={t('fields.new_password')} name="password" type="password" autoComplete="new-password" required help={t('auth.password_rule')} error={form.field('password')} />
      <Field label={t('fields.password_confirmation')} name="password_confirmation" type="password" autoComplete="new-password" required />
      <div>
        <Button type="submit" disabled={form.pending}>
          {form.pending && <Spinner />}
          {t('account.change_password')}
        </Button>
      </div>
    </form>
  )
}

function TwoFactorCard() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const qc = useQueryClient()
  const form = useApiForm()
  const [setup, setSetup] = useState<{ qr_svg: string; secret: string } | null>(null)
  const [codes, setCodes] = useState<string[] | null>(null)
  const [password, setPassword] = useState('')

  const enabled = user?.two_factor_enabled

  const start = () => form.submit(async () => setSetup(await post('/me/two-factor', { password })))
  const confirm = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const code = String(new FormData(e.currentTarget).get('code'))
    return form.submit(async () => {
      const res = await post<{ recovery_codes: string[] }>('/me/two-factor/confirm', { code })
      setCodes(res.recovery_codes)
      setSetup(null)
      setPassword('')
      await qc.invalidateQueries({ queryKey: ['me'] })
    })
  }
  const disable = () =>
    form.submit(async () => {
      await del('/me/two-factor', { password })
      setPassword('')
      setCodes(null)
      await qc.invalidateQueries({ queryKey: ['me'] })
    })
  const regenerate = () =>
    form.submit(async () => {
      setCodes((await post<{ recovery_codes: string[] }>('/me/two-factor/recovery-codes', { password })).recovery_codes)
      setPassword('')
    })

  return (
    <section className="flex flex-col gap-4 rounded-lg border bg-card p-5" aria-labelledby="h-2fa">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 id="h-2fa" className="font-semibold">
          {t('account.two_factor')}
        </h2>
        <Badge variant={enabled ? 'default' : 'secondary'} className={enabled ? 'bg-success-soft text-success' : ''}>
          {enabled ? t('account.two_factor_on') : t('account.two_factor_off')}
        </Badge>
      </div>
      <p className="text-muted-foreground">{t('account.two_factor_help')}</p>
      {form.formError && <FormAlert>{form.formError}</FormAlert>}

      {codes && (
        <div className="rounded-md bg-muted p-4">
          <p className="mb-3 text-sm font-medium">{t('account.recovery_codes_help')}</p>
          <ul dir="ltr" className="grid grid-cols-2 gap-1 font-mono text-sm">
            {codes.map((c) => (
              <li key={c}>{c}</li>
            ))}
          </ul>
        </div>
      )}

      {setup ? (
        <form onSubmit={confirm} className="flex flex-col gap-4" noValidate>
          <p>{t('account.two_factor_scan')}</p>
          <div className="w-fit rounded-md bg-white p-3" dangerouslySetInnerHTML={{ __html: setup.qr_svg }} role="img" aria-label={t('account.qr_code')} />
          <p className="text-sm text-muted-foreground">
            {t('account.two_factor_secret')} <code dir="ltr" className="break-all font-mono text-foreground">{setup.secret}</code>
          </p>
          <Field label={t('auth.two_factor.code')} name="code" inputMode="numeric" autoComplete="one-time-code" dir="ltr" required error={form.field('code')} />
          <div className="flex flex-wrap gap-2">
            <Button type="submit" disabled={form.pending}>
              {form.pending && <Spinner />}
              {t('account.two_factor_confirm')}
            </Button>
            <Button type="button" variant="ghost" onClick={() => setSetup(null)}>
              {t('common.cancel')}
            </Button>
          </div>
        </form>
      ) : (
        <div className="flex flex-col gap-4">
          <Field
            label={t('fields.current_password')}
            name="password-2fa"
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            error={form.field('password')}
          />
          <div className="flex flex-wrap gap-2">
            {enabled ? (
              <>
                <Button variant="outline" onClick={regenerate} disabled={!password || form.pending}>
                  {t('account.new_recovery_codes')}
                </Button>
                <Button variant="destructive" onClick={disable} disabled={!password || form.pending}>
                  {t('account.two_factor_disable')}
                </Button>
              </>
            ) : (
              <Button onClick={start} disabled={!password || form.pending}>
                {form.pending ? <Spinner /> : <ShieldCheck aria-hidden />}
                {t('account.two_factor_enable')}
              </Button>
            )}
          </div>
        </div>
      )}
    </section>
  )
}

function DevicesCard() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const devices = useQuery({ queryKey: ['devices'], queryFn: () => get<DevicesResponse>('/auth/devices') })
  const refresh = () => qc.invalidateQueries({ queryKey: ['devices'] })
  const remove = useMutation({ mutationFn: (id: number) => del(`/auth/devices/${id}`), onSuccess: refresh })
  const others = useMutation({ mutationFn: () => post('/auth/devices/sign-out-others'), onSuccess: refresh })
  const list = devices.data?.data ?? []
  const limit = devices.data?.device_limit

  return (
    <section className="flex flex-col gap-4 rounded-lg border bg-card p-5" aria-labelledby="h-devices">
      <h2 id="h-devices" className="font-semibold">
        {t('account.devices')}
      </h2>
      <p className="text-muted-foreground">{devices.data?.one_sign_in ? t('account.devices_help_single') : t('account.devices_help')}</p>
      {limit && (
        <p className="text-sm text-muted-foreground">{t('account.device_limit', { used: limit.used, max: limit.max })}</p>
      )}
      {devices.isPending ? (
        <ListSkeleton rows={2} />
      ) : devices.isError ? (
        <ErrorState onRetry={() => devices.refetch()} />
      ) : list.length === 0 ? (
        <p className="text-sm text-muted-foreground">{t('account.no_devices')}</p>
      ) : (
        <ul className="divide-y">
          {list.map((d) => {
            const Icon = d.platform === 'web' ? Laptop : Smartphone
            return (
              <li key={d.id} className="flex items-center gap-3 py-3">
                <Icon aria-hidden className="size-5 shrink-0 text-muted-foreground" />
                <div className="min-w-0 flex-1">
                  <p className="truncate font-medium">
                    <bdi>{d.name}</bdi>
                  </p>
                  <p className="text-sm text-muted-foreground">
                    {d.kind === 'app' ? t('account.kind_app') : t('account.kind_web')}
                    {' · '}
                    {d.current ? t('account.this_device') : d.last_used_at ? formatRelative(d.last_used_at) : '—'}
                  </p>
                </div>
                {!d.current && (
                  <Button variant="ghost" onClick={() => remove.mutate(d.id)} disabled={remove.isPending}>
                    {t('account.sign_out_device')}
                  </Button>
                )}
              </li>
            )
          })}
        </ul>
      )}
      {list.filter((d) => !d.current).length > 1 && (
        <Button variant="outline" className="self-start" onClick={() => others.mutate()} disabled={others.isPending}>
          {others.isPending && <Spinner />}
          {t('account.sign_out_others')}
        </Button>
      )}
    </section>
  )
}

export default function Security() {
  const { t } = useTranslation()
  return (
    <>
      <PageHeader title={t('nav.account')} />
      <AccountTabs />
      <div className="grid grid-cols-1 max-w-xl gap-6">
        <PasswordCard />
        <TwoFactorCard />
        <DevicesCard />
      </div>
    </>
  )
}
