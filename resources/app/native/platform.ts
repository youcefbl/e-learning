/**
 * Where the app runs. Inside Capacitor the page is served from capacitor://localhost
 * (iOS) or https://localhost (Android), so the API is on another origin and the app
 * signs in with a bearer token instead of a cookie.
 */
type CapacitorGlobal = { isNativePlatform?: () => boolean; getPlatform?: () => string }

function capacitor(): CapacitorGlobal | undefined {
  return (globalThis as { Capacitor?: CapacitorGlobal }).Capacitor
}

export const isNative = (): boolean => Boolean(capacitor()?.isNativePlatform?.())

export const platform = (): 'ios' | 'android' | 'web' => {
  const p = capacitor()?.getPlatform?.()
  return p === 'ios' || p === 'android' ? p : 'web'
}

export const authMode = (): 'cookie' | 'token' =>
  isNative() || import.meta.env.VITE_AUTH_MODE === 'token' ? 'token' : 'cookie'

export const apiOrigin = (): string =>
  (import.meta.env.VITE_API_URL as string | undefined)?.replace(/\/$/, '') || window.location.origin
