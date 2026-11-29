import type { LucideIcon } from 'lucide-react'
import { AlertTriangle, Inbox } from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'

export function EmptyState({ icon: Icon = Inbox, title, body, action, className }: {
  icon?: LucideIcon
  title: string
  body?: string
  action?: ReactNode
  className?: string
}) {
  return (
    <div className={cn('flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-12 text-center', className)}>
      <Icon aria-hidden className="size-10 text-muted-foreground" strokeWidth={1.5} />
      <h2 className="text-lg font-semibold">{title}</h2>
      {body && <p className="max-w-[48ch] text-muted-foreground">{body}</p>}
      {action}
    </div>
  )
}

export function ErrorState({ message, onRetry }: { message?: string; onRetry?: () => void }) {
  const { t } = useTranslation()
  return (
    <div role="alert" className="flex flex-col items-center gap-3 rounded-lg border border-destructive/30 bg-destructive-soft px-6 py-10 text-center">
      <AlertTriangle aria-hidden className="size-8 text-destructive" strokeWidth={1.75} />
      <p className="font-medium">{message ?? t('errors.generic')}</p>
      {onRetry && (
        <Button variant="outline" onClick={onRetry}>
          {t('common.retry')}
        </Button>
      )}
    </div>
  )
}

export function ListSkeleton({ rows = 3 }: { rows?: number }) {
  const { t } = useTranslation()
  return (
    <div aria-busy="true" aria-label={t('common.loading')} className="flex flex-col gap-3">
      {Array.from({ length: rows }, (_, i) => (
        <Skeleton key={i} className="h-20 w-full rounded-lg" />
      ))}
    </div>
  )
}

export function FullPageSpinner() {
  const { t } = useTranslation()
  return (
    <div className="grid grid-cols-1 min-h-dvh place-items-center" aria-busy="true">
      <span className="sr-only">{t('common.loading')}</span>
      <span aria-hidden className="size-8 animate-spin rounded-full border-2 border-primary border-t-transparent" />
    </div>
  )
}

/** Before the app knows who is signed in: the server could not be reached. */
export function FullPageError({ onRetry }: { onRetry: () => void }) {
  const { t } = useTranslation()
  return (
    <main className="grid grid-cols-1 min-h-dvh place-items-center p-4">
      <div className="w-full max-w-sm">
        <ErrorState message={t('errors.network')} onRetry={onRetry} />
      </div>
    </main>
  )
}
