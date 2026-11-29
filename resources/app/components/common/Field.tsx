import { useId, type ComponentProps, type ReactNode } from 'react'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { cn } from '@/lib/utils'

/** Label above, input, help or error below. The error is announced and linked with aria-describedby. */
export function Field({ label, error, help, className, children, ...input }: ComponentProps<typeof Input> & {
  label: string
  error?: string
  help?: ReactNode
  children?: ReactNode
}) {
  const id = useId()
  const describedBy = error ? `${id}-error` : help ? `${id}-help` : undefined
  return (
    <div className={cn('flex flex-col gap-1.5', className)}>
      <Label htmlFor={id}>{label}</Label>
      {children ?? <Input id={id} aria-invalid={!!error || undefined} aria-describedby={describedBy} {...input} />}
      {error ? (
        <p id={`${id}-error`} role="alert" className="text-sm text-destructive">
          {error}
        </p>
      ) : (
        help && (
          <p id={`${id}-help`} className="text-sm text-muted-foreground">
            {help}
          </p>
        )
      )}
    </div>
  )
}
