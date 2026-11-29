import { Upload, X } from 'lucide-react'
import { useId, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { formatBytes } from '@/lib/format'
import type { MediaItem } from '@/lib/types'
import { ACCEPT, uploadFile } from '@/lib/upload'

/** Pick a file, upload it straight to storage with progress, report the ready media. */
export function FileDrop({ kind, label, current, onUploaded, onClear }: {
  kind: MediaItem['kind']
  label: string
  current?: MediaItem | null
  onUploaded: (m: MediaItem) => unknown
  onClear?: () => void
}) {
  const { t } = useTranslation()
  const id = useId()
  const input = useRef<HTMLInputElement>(null)
  const [progress, setProgress] = useState<number | null>(null)
  const [error, setError] = useState<string | null>(null)

  const pick = async (file: File | undefined) => {
    if (!file) return
    setError(null)
    setProgress(0)
    try {
      await onUploaded(await uploadFile(file, kind, setProgress))
    } catch (e) {
      setError(e instanceof Error ? e.message : t('errors.generic'))
    } finally {
      setProgress(null)
      if (input.current) input.current.value = ''
    }
  }

  return (
    <div className="flex flex-col gap-1.5">
      <span id={`${id}-label`} className="text-sm font-medium">
        {label}
      </span>
      <div className="flex flex-wrap items-center gap-3 rounded-md border border-dashed bg-background p-3">
        {current ? (
          <div className="flex min-w-0 flex-1 items-center gap-3">
            {current.kind === 'image' && current.url ? <img src={current.url} alt="" className="h-14 w-24 rounded object-cover" /> : null}
            <div className="min-w-0">
              <p className="truncate text-sm font-medium"><bdi>{current.name}</bdi></p>
              <p className="text-xs text-muted-foreground">{formatBytes(current.size)}</p>
            </div>
          </div>
        ) : (
          <p className="flex-1 text-sm text-muted-foreground">{t('upload.none')}</p>
        )}
        {progress !== null ? (
          <div className="flex w-40 items-center gap-2" role="progressbar" aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100} aria-labelledby={`${id}-label`}>
            <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
              <div className="h-full bg-primary transition-[width]" style={{ width: `${progress}%` }} />
            </div>
            <span className="text-xs tabular-nums">{progress}%</span>
          </div>
        ) : (
          <div className="flex gap-2">
            <Button type="button" variant="outline" onClick={() => input.current?.click()} aria-describedby={`${id}-label`}>
              <Upload aria-hidden />
              {current ? t('upload.replace') : t('upload.choose')}
            </Button>
            {current && onClear && (
              <Button type="button" variant="ghost" size="icon" onClick={onClear} aria-label={t('upload.remove')}>
                <X aria-hidden />
              </Button>
            )}
          </div>
        )}
        <input ref={input} type="file" accept={ACCEPT[kind]} className="sr-only" tabIndex={-1} aria-labelledby={`${id}-label`} onChange={(e) => pick(e.target.files?.[0])} />
      </div>
      {error && (
        <p role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  )
}
