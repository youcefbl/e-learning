import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { useAppConfig } from '@/lib/app-config'

/**
 * Cloudflare Turnstile, the bot check on sign-up and forgotten password (decision 61). Shown
 * only when the server has a site key. A token works once: change `resetKey` after each
 * failed submit to get a new one. Inside the mobile apps, the widget's allowed hostnames in
 * Cloudflare must include "localhost" (the Capacitor web view).
 */
type TurnstileApi = {
  render: (el: HTMLElement, options: Record<string, unknown>) => string
  remove: (id: string) => void
}

let loading: Promise<void> | null = null

function loadScript(): Promise<void> {
  loading ??= new Promise<void>((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
    s.async = true
    s.onload = () => resolve()
    s.onerror = () => {
      loading = null
      reject(new Error('turnstile'))
    }
    document.head.appendChild(s)
  })
  return loading
}

export function Turnstile({ action, onToken, resetKey = 0, error }: { action: string; onToken: (token: string | null) => void; resetKey?: number; error?: string }) {
  const config = useAppConfig()
  const { i18n } = useTranslation()
  const box = useRef<HTMLDivElement>(null)
  const tokenRef = useRef(onToken)
  tokenRef.current = onToken
  const siteKey = config.data?.turnstile_site_key

  useEffect(() => {
    if (!siteKey || !box.current) return
    let id: string | undefined
    let cancelled = false
    tokenRef.current(null)
    loadScript()
      .then(() => {
        const api = (window as unknown as { turnstile?: TurnstileApi }).turnstile
        if (cancelled || !box.current || !api) return
        id = api.render(box.current, {
          sitekey: siteKey,
          action,
          language: i18n.resolvedLanguage ?? 'auto',
          theme: 'auto',
          callback: (token: string) => tokenRef.current(token),
          'expired-callback': () => tokenRef.current(null),
          'error-callback': () => tokenRef.current(null),
        })
      })
      .catch(() => {})
    return () => {
      cancelled = true
      const api = (window as unknown as { turnstile?: TurnstileApi }).turnstile
      if (id && api) api.remove(id)
    }
  }, [siteKey, action, resetKey, i18n.resolvedLanguage])

  if (!siteKey) return null
  return (
    <div className="flex flex-col gap-1">
      <div ref={box} className="min-h-[65px]" />
      {error && (
        <p role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  )
}
