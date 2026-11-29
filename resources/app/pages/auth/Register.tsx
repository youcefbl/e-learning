import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useNavigate } from 'react-router'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { FullPageSpinner } from '@/components/common/States'
import { Turnstile } from '@/components/common/Turnstile'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { useAppConfig } from '@/lib/app-config'
import { useAuth } from '@/lib/auth'
import { apiOrigin } from '@/native/platform'

export default function Register() {
  const { t } = useTranslation()
  const { register } = useAuth()
  const navigate = useNavigate()
  const config = useAppConfig()
  const form = useApiForm()
  const [botToken, setBotToken] = useState<string | null>(null)
  const [attempt, setAttempt] = useState(0)

  if (config.isPending) return <FullPageSpinner />
  if (config.data && !config.data.registration_open) return <Navigate to="/login" replace />

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const d = new FormData(e.currentTarget)
    const user = await form.submit(() =>
      register({
        name: String(d.get('name')),
        email: String(d.get('email')),
        phone: String(d.get('phone') || '') || undefined,
        password: String(d.get('password')),
        password_confirmation: String(d.get('password_confirmation')),
        turnstile_token: botToken,
      }),
    )
    if (user) navigate('/', { replace: true })
    else setAttempt((n) => n + 1) // a Turnstile token works once
  }

  return (
    <AuthLayout
      title={t('auth.register.title')}
      subtitle={t('auth.register.subtitle')}
      footer={
        <>
          {t('auth.register.have_account')}{' '}
          <Link to="/login" className="inline-flex min-h-11 min-w-11 items-center justify-center px-1 font-medium text-primary underline-offset-4 hover:underline">
            {t('auth.login.submit')}
          </Link>
        </>
      }
    >
      <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        {form.formError && <FormAlert>{form.formError}</FormAlert>}
        <Field label={t('fields.name')} name="name" autoComplete="name" required error={form.field('name')} />
        <Field label={t('fields.email')} name="email" type="email" autoComplete="email" inputMode="email" required error={form.field('email')} />
        <Field label={t('fields.phone_optional')} name="phone" type="tel" autoComplete="tel" inputMode="tel" dir="ltr" error={form.field('phone')} />
        <Field label={t('fields.password')} name="password" type="password" autoComplete="new-password" required help={t('auth.password_rule')} error={form.field('password')} />
        <Field label={t('fields.password_confirmation')} name="password_confirmation" type="password" autoComplete="new-password" required />
        <p className="text-sm text-muted-foreground">
          {t('auth.register.legal')}{' '}
          <a href={`${apiOrigin()}/terms`} target="_blank" rel="noopener" className="font-medium text-primary underline underline-offset-4">
            {t('auth.register.terms')}
          </a>{' '}
          ·{' '}
          <a href={`${apiOrigin()}/privacy`} target="_blank" rel="noopener" className="font-medium text-primary underline underline-offset-4">
            {t('auth.register.privacy')}
          </a>
        </p>
        <Turnstile action="register" onToken={setBotToken} resetKey={attempt} error={form.field('turnstile_token')} />
        <Button type="submit" size="lg" disabled={form.pending || (!!config.data?.turnstile_site_key && !botToken)}>
          {form.pending && <Spinner />}
          {t('auth.register.submit')}
        </Button>
      </form>
    </AuthLayout>
  )
}
