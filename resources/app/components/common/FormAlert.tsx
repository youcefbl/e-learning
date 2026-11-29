import { AlertCircle, CheckCircle2, Info } from 'lucide-react'
import { cn } from '@/lib/utils'

const TONES = {
  error: { icon: AlertCircle, className: 'bg-destructive-soft text-destructive' },
  success: { icon: CheckCircle2, className: 'bg-success-soft text-success' },
  info: { icon: Info, className: 'bg-muted text-foreground' },
} as const

export function FormAlert({ tone = 'error', children }: { tone?: keyof typeof TONES; children: React.ReactNode }) {
  const { icon: Icon, className } = TONES[tone]
  return (
    <div role={tone === 'error' ? 'alert' : 'status'} className={cn('flex items-start gap-2 rounded-md px-3 py-2.5 text-sm', className)}>
      <Icon aria-hidden className="mt-0.5 size-4 shrink-0" />
      <div>{children}</div>
    </div>
  )
}
