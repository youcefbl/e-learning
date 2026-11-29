import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'

/** Bar with its percentage spoken and shown. */
export function ProgressBar({ value, label, className, showValue = true }: { value: number; label?: string; className?: string; showValue?: boolean }) {
  const { t } = useTranslation()
  const v = Math.max(0, Math.min(100, Math.round(value)))
  return (
    <div className={cn('flex items-center gap-3', className)}>
      <div role="progressbar" aria-valuenow={v} aria-valuemin={0} aria-valuemax={100} aria-label={label ?? t('learn.progress')} className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
        <div className="h-full rounded-full bg-primary transition-[width] duration-300" style={{ width: `${v}%` }} />
      </div>
      {showValue && <span className="w-10 text-end text-sm font-semibold tabular-nums">{v}%</span>}
    </div>
  )
}
