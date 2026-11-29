import { useMutation } from '@tanstack/react-query'
import { MailWarning } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { post } from '@/lib/api'
import { useAuth } from '@/lib/auth'

export function VerifyEmailBanner() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const resend = useMutation({ mutationFn: () => post('/auth/verification-notification') })

  if (!user || user.email_verified) return null

  return (
    <div role="status" className="border-b bg-warning-soft">
      <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm lg:px-8">
        <MailWarning aria-hidden className="size-5 shrink-0 text-warning" />
        <p className="flex-1">{resend.isSuccess ? t('auth.verify.sent', { email: user.email }) : t('auth.verify.banner', { email: user.email })}</p>
        {!resend.isSuccess && (
          <Button variant="outline" size="sm" className="min-h-11 sm:min-h-9" onClick={() => resend.mutate()} disabled={resend.isPending}>
            {t('auth.verify.resend')}
          </Button>
        )}
      </div>
    </div>
  )
}
