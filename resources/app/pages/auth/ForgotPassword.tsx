import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { Turnstile } from '@/components/common/Turnstile'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { post } from '@/lib/api'
import { useAppConfig } from '@/lib/app-config'

export default function ForgotPassword() {
  const { t } = useTranslation()
  const form = useApiForm()
  const [sent, setSent] = useState(false)
  const config = useAppConfig()
  const [botToken, setBotToken] = useState<string | null>(null)
  const [attempt, setAttempt] = useState(0)

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const email = String(new FormData(e.currentTarget).get('email'))
    if (await form.submit(() => post('/auth/forgot-password', { email, turnstile_token: botToken }))) setSent(true)
    else setAttempt((n) => n + 1) // a Turnstile token works once
  }

  return (
    <AuthLayout
      title={t('auth.forgot.title')}
      subtitle={t('auth.forgot.subtitle')}
      footer={
        <Link to="/login" className="inline-flex min-h-11 items-center font-medium text-primary underline-offset-4 hover:underline">
          {t('auth.back_to_login')}
        </Link>
      }
    >
      {sent ? (
        <FormAlert tone="success">{t('auth.forgot.sent')}</FormAlert>
      ) : (
        <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
          {form.formError && <FormAlert>{form.formError}</FormAlert>}
          <Field label={t('fields.email')} name="email" type="email" autoComplete="email" inputMode="email" required error={form.field('email')} />
          <Turnstile action="forgot_password" onToken={setBotToken} resetKey={attempt} error={form.field('turnstile_token')} />
          <Button type="submit" size="lg" disabled={form.pending || (!!config.data?.turnstile_site_key && !botToken)}>
            {form.pending && <Spinner />}
            {t('auth.forgot.submit')}
          </Button>
        </form>
      )}
    </AuthLayout>
  )
}
