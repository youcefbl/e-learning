import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { post } from '@/lib/api'

export default function ResetPassword() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const form = useApiForm()
  const [done, setDone] = useState(false)

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const d = new FormData(e.currentTarget)
    const ok = await form.submit(() =>
      post('/auth/reset-password', {
        token: params.get('token'),
        email: params.get('email'),
        password: d.get('password'),
        password_confirmation: d.get('password_confirmation'),
      }),
    )
    if (ok) setDone(true)
  }

  return (
    <AuthLayout title={t('auth.reset.title')} subtitle={params.get('email') ?? undefined}>
      {done ? (
        <div className="flex flex-col gap-4">
          <FormAlert tone="success">{t('auth.reset.done')}</FormAlert>
          <Button asChild size="lg">
            <Link to="/login">{t('auth.login.submit')}</Link>
          </Button>
        </div>
      ) : (
        <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
          {(form.formError || form.field('email')) && <FormAlert>{form.formError ?? form.field('email')}</FormAlert>}
          <Field label={t('fields.new_password')} name="password" type="password" autoComplete="new-password" required help={t('auth.password_rule')} error={form.field('password')} />
          <Field label={t('fields.password_confirmation')} name="password_confirmation" type="password" autoComplete="new-password" required />
          <Button type="submit" size="lg" disabled={form.pending}>
            {form.pending && <Spinner />}
            {t('auth.reset.submit')}
          </Button>
        </form>
      )}
    </AuthLayout>
  )
}
