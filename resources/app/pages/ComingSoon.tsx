import type { LucideIcon } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { PageHeader } from '@/components/common/PageHeader'
import { EmptyState } from '@/components/common/States'

/** Navigation targets that later phases fill in. */
export default function ComingSoon({ title, icon }: { title: string; icon: LucideIcon }) {
  const { t } = useTranslation()
  return (
    <>
      <PageHeader title={t(title)} />
      <EmptyState icon={icon} title={t('common.coming_soon')} body={t('common.coming_soon_body')} />
    </>
  )
}
