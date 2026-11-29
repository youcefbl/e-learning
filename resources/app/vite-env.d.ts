/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_API_URL?: string
  readonly VITE_AUTH_MODE?: 'cookie' | 'token'
  readonly VITE_APP_VERSION?: string
  /** '1' in the Capacitor bundle (served from the web view root, not /app). */
  readonly VITE_MOBILE?: string
  readonly VITE_REVERB_APP_KEY?: string
}
