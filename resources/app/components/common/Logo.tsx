import { useAppConfig } from '@/lib/app-config'
import { cn } from '@/lib/utils'

/** Placeholder mark until the real logo exists (docs/DECISIONS.md, item A). */
export function Logo({ className }: { className?: string }) {
  const { data } = useAppConfig()
  return (
    <span className={cn('inline-flex items-center gap-2 font-semibold text-foreground', className)}>
      <span aria-hidden className="grid grid-cols-1 size-8 place-items-center rounded-md bg-primary text-primary-foreground text-base font-bold">
        {(data?.name ?? 'T').slice(0, 1)}
      </span>
      <span className="text-lg">{data?.name ?? 'Taalim'}</span>
    </span>
  )
}
