import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { FormAlert } from '@/components/common/FormAlert'
import { FullPageSpinner } from '@/components/common/States'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { Button } from '@/components/ui/button'
import { http } from '@/lib/api'

/** Opened from the email link: /app/verify-email?url=<signed API path>. */
export default function VerifyEmail() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const qc = useQueryClient()
  const signed = params.get('url') ?? ''

  const result = useQuery({
    queryKey: ['verify-email', signed],
    enabled: signed.startsWith('/api/v1/auth/verify-email/'),
    retry: false,
    queryFn: async () => {
      // The signed path already contains /api/v1; post it relative to the API origin.
      await http.post(signed.replace(/^\/api\/v1/, ''))
      await qc.invalidateQueries({ queryKey: ['me'] })
      return true
    },
  })

  if (result.isLoading) return <FullPageSpinner />

  return (
    <AuthLayout title={t('auth.verify.title')}>
      <div className="flex flex-col gap-4">
        {result.isSuccess ? <FormAlert tone="success">{t('auth.verify.done')}</FormAlert> : <FormAlert>{t('auth.verify.invalid')}</FormAlert>}
        <Button asChild size="lg">
          <Link to="/">{t('auth.verify.continue')}</Link>
        </Button>
      </div>
    </AuthLayout>
  )
}
