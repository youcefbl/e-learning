import { useQueryClient } from '@tanstack/react-query'
import { ExternalLink, LogOut } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { NavLink, useNavigate } from 'react-router'
import { Field } from '@/components/common/Field'
import { FormAlert } from '@/components/common/FormAlert'
import { PageHeader } from '@/components/common/PageHeader'
import { ThemePicker } from '@/components/common/ThemeSwitcher'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { useApiForm } from '@/hooks/use-api-form'
import { patch } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import type { User } from '@/lib/types'
import { cn } from '@/lib/utils'
import { openExternal } from '@/native/external'
import { apiOrigin } from '@/native/platform'

export function AccountTabs() {
  const { t } = useTranslation()
  const tab = ({ isActive }: { isActive: boolean }) =>
    cn(
      'inline-flex min-h-11 min-w-11 items-center justify-center border-b-2 px-2 font-medium text-muted-foreground',
      isActive ? 'border-primary text-primary' : 'border-transparent hover:text-foreground',
    )
  return (
    <nav aria-label={t('nav.account')} className="mb-6 flex gap-6 border-b">
      <NavLink to="/account" end className={tab}>
        {t('account.profile')}
      </NavLink>
      <NavLink to="/account/security" className={tab}>
        {t('account.security')}
      </NavLink>
      <NavLink to="/subscription" className={tab}>
        {t('subscription.title')}
      </NavLink>
    </nav>
  )
}

export default function Account() {
  const { t } = useTranslation()
  const { user, setUser, logout } = useAuth()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const form = useApiForm()
  const [saved, setSaved] = useState(false)

  if (!user) return null

  const onSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    setSaved(false)
    const d = new FormData(e.currentTarget)
    const updated = await form.submit(() =>
      patch<User>('/me', { name: d.get('name'), email: d.get('email'), phone: d.get('phone') || null }),
    )
    if (updated) {
      setUser(updated)
      setSaved(true)
      void qc.invalidateQueries({ queryKey: ['me'] })
    }
  }

  return (
    <>
      <PageHeader title={t('nav.account')} />
      <AccountTabs />
      <div className="grid grid-cols-1 max-w-xl gap-6">
        <form onSubmit={onSubmit} className="flex flex-col gap-4 rounded-lg border bg-card p-5" noValidate>
          <h2 className="font-semibold">{t('account.profile')}</h2>
          {saved && <FormAlert tone="success">{t('common.saved')}</FormAlert>}
          {form.formError && <FormAlert>{form.formError}</FormAlert>}
          <Field label={t('fields.name')} name="name" defaultValue={user.name} autoComplete="name" required error={form.field('name')} />
          <Field
            label={t('fields.email')}
            name="email"
            type="email"
            defaultValue={user.email}
            autoComplete="email"
            required
            help={t('account.email_change_help')}
            error={form.field('email')}
          />
          <Field label={t('fields.phone_optional')} name="phone" type="tel" dir="ltr" defaultValue={user.phone ?? ''} autoComplete="tel" error={form.field('phone')} />
          <div>
            <Button type="submit" disabled={form.pending}>
              {form.pending && <Spinner />}
              {t('common.save')}
            </Button>
          </div>
        </form>

        <ThemePicker />

        <div className="flex flex-col gap-2 lg:hidden">
          {user.can_open_admin && (
            <Button variant="outline" onClick={() => openExternal(`${apiOrigin()}/admin`)}>
              <ExternalLink aria-hidden />
              {t('nav.admin')}
            </Button>
          )}
          <Button
            variant="outline"
            onClick={async () => {
              await logout()
              navigate('/login', { replace: true })
            }}
          >
            <LogOut aria-hidden className="rtl:-scale-x-100" />
            {t('auth.logout')}
          </Button>
        </div>
      </div>
    </>
  )
}
