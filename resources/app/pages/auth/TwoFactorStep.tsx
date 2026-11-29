import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { useAuth } from '@/lib/auth'

export function TwoFactorStep({ challenge, onDone, onRestart }: { challenge: string; onDone: () => void; onRestart: () => void }) {
  const { t } = useTranslation()
  const { twoFactor } = useAuth()
  const form = useApiForm()
  const [recovery, setRecovery] = useState(false)

  const expired = form.error?.code === 'challenge_expired' || form.error?.code === 'challenge_invalid'

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const value = String(new FormData(e.currentTarget).get('code') ?? '')
    const user = await form.submit(() => twoFactor(challenge, recovery ? { recovery_code: value } : { code: value }))
    if (user) onDone()
  }

  return (
    <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
      {form.formError && (
        <FormAlert>
          {form.formError}{' '}
          {expired && (
            <button type="button" className="font-medium underline" onClick={onRestart}>
              {t('auth.two_factor.restart')}
            </button>
          )}
        </FormAlert>
      )}
      {recovery ? (
        <Field key="recovery" label={t('auth.two_factor.recovery_code')} name="code" autoComplete="off" autoFocus required error={form.field('recovery_code')} />
      ) : (
        <Field
          key="code"
          label={t('auth.two_factor.code')}
          name="code"
          inputMode="numeric"
          autoComplete="one-time-code"
          pattern="[0-9 ]*"
          maxLength={7}
          autoFocus
          required
          dir="ltr"
          className="[&_input]:text-center [&_input]:text-lg [&_input]:tracking-[0.3em]"
          error={form.field('code')}
        />
      )}
      <Button type="submit" size="lg" disabled={form.pending}>
        {form.pending && <Spinner />}
        {t('auth.two_factor.submit')}
      </Button>
      <Button type="button" variant="link" onClick={() => setRecovery((r) => !r)}>
        {recovery ? t('auth.two_factor.use_code') : t('auth.two_factor.use_recovery')}
      </Button>
    </form>
  )
}
