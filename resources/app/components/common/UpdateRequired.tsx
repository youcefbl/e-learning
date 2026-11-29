import { useTranslation } from 'react-i18next'
import { useAppConfig } from '@/lib/app-config'
import { isNative } from '@/native/platform'

const parse = (v: string) => v.split('.').map((n) => Number.parseInt(n, 10) || 0)
export const olderThan = (a: string, b: string) => {
  const [x, y] = [parse(a), parse(b)]
  for (let i = 0; i < 3; i++) if ((x[i] ?? 0) !== (y[i] ?? 0)) return (x[i] ?? 0) < (y[i] ?? 0)
  return false
}

/** Mobile apps below the server's minimum version are asked to update. */
export function UpdateRequired({ children }: { children: React.ReactNode }) {
  const { t } = useTranslation()
  const config = useAppConfig()
  const version = import.meta.env.VITE_APP_VERSION
  if (isNative() && version && config.data && olderThan(version, config.data.mobile.min_version)) {
    return (
      <main className="grid grid-cols-1 min-h-dvh place-items-center p-6 text-center">
        <div className="flex max-w-sm flex-col gap-3">
          <h1 className="text-xl font-semibold">{t('app.update_title')}</h1>
          <p className="text-muted-foreground">{t('app.update_body')}</p>
        </div>
      </main>
    )
  }
  return children
}
