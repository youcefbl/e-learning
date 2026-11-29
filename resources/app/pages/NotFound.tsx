import { SearchX } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '@/components/common/States'
import { Button } from '@/components/ui/button'

export default function NotFound() {
  const { t } = useTranslation()
  return (
    <div className="py-12">
      <h1 className="sr-only">{t('errors.not_found')}</h1>
      <EmptyState
        icon={SearchX}
        title={t('errors.not_found')}
        body={t('errors.not_found_body')}
        action={
          <Button asChild>
            <Link to="/">{t('nav.home')}</Link>
          </Button>
        }
      />
    </div>
  )
}
