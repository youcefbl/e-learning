import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { useAppConfig } from '@/lib/app-config'
import { useAuth } from '@/lib/auth'
import { signedOutNotice } from '@/lib/device'
import { authMode } from '@/native/platform'
import { TwoFactorStep } from '@/pages/auth/TwoFactorStep'

export default function Login() {
  const { t } = useTranslation()
  const { login } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const config = useAppConfig()
  const form = useApiForm()
  const [challenge, setChallenge] = useState<string | null>(null)
  const [remember, setRemember] = useState(true)
  // Why this device was signed out (another device signed in, or signed out everywhere).
  const [notice] = useState(() => signedOutNotice.take())

  const next = (location.state as { from?: string } | null)?.from ?? '/'

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const data = new FormData(e.currentTarget)
    const res = await form.submit(() => login(String(data.get('email')), String(data.get('password')), remember))
    if (!res) return
    if (res.two_factor) setChallenge(res.challenge)
    else navigate(next, { replace: true })
  }

  if (challenge) {
    return (
      <AuthLayout title={t('auth.two_factor.title')} subtitle={t('auth.two_factor.subtitle')}>
        <TwoFactorStep challenge={challenge} onDone={() => navigate(next, { replace: true })} onRestart={() => setChallenge(null)} />
      </AuthLayout>
    )
  }

  return (
    <AuthLayout
      title={t('auth.login.title')}
      subtitle={t('auth.login.subtitle')}
      footer={
        config.data?.registration_open && (
          <>
            {t('auth.login.no_account')}{' '}
            <Link to="/register" className="inline-flex min-h-11 min-w-11 items-center justify-center px-1 font-medium text-primary underline-offset-4 hover:underline">
              {t('auth.login.create_account')}
            </Link>
          </>
        )
      }
    >
      <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        {form.formError ? <FormAlert>{form.formError}</FormAlert> : notice && <FormAlert tone="info">{notice}</FormAlert>}
        <Field label={t('fields.email')} name="email" type="email" autoComplete="email" inputMode="email" required error={form.field('email')} />
        <Field label={t('fields.password')} name="password" type="password" autoComplete="current-password" required error={form.field('password')} />
        <div className="flex flex-wrap items-center justify-between gap-2">
          {authMode() === 'cookie' && (
            <div className="flex min-h-11 items-center gap-2">
              <Checkbox id="remember" checked={remember} onCheckedChange={(v) => setRemember(v === true)} className="size-5" />
              <Label htmlFor="remember" className="font-normal">
                {t('auth.login.remember')}
              </Label>
            </div>
          )}
          <Link to="/forgot-password" className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline-offset-4 hover:underline">
            {t('auth.login.forgot')}
          </Link>
        </div>
        <Button type="submit" size="lg" disabled={form.pending}>
          {form.pending && <Spinner />}
          {t('auth.login.submit')}
        </Button>
      </form>
    </AuthLayout>
  )
}
