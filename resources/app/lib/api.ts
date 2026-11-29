import axios, { AxiosError, type AxiosRequestConfig } from 'axios'
import { deviceId, SIGNED_OUT_CODES, signedOutNotice } from '@/lib/device'
import i18n from '@/lib/i18n'
import { apiOrigin, authMode } from '@/native/platform'
import { secureStorage } from '@/native/secure-storage'

/** Error shape returned by every API endpoint: {error: {code, message, fields?}}. */
export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public fields: Record<string, string[]> = {},
    public extra: Record<string, unknown> = {},
  ) {
    super(message)
  }

  field(name: string): string | undefined {
    return this.fields[name]?.[0]
  }
}

/**
 * Worth retrying: the network dropped (status 0), the server was busy (408, 429) or failed (5xx).
 * Other 4xx answers are final. Used for every query, so a flaky mobile connection or a brief
 * rate limit does not show an error, or sign the user out.
 */
export const isTransient = (e: unknown) =>
  !(e instanceof ApiError) || e.status === 0 || e.status === 408 || (e.status === 429 && e.code !== 'content_limit') || e.status >= 500

export const shouldRetry = (count: number, e: unknown) => isTransient(e) && count < 3

const TOKEN_KEY = 'taalim.token'

export const tokenStore = {
  get: () => secureStorage.get(TOKEN_KEY),
  set: (t: string) => secureStorage.set(TOKEN_KEY, t),
  clear: () => secureStorage.remove(TOKEN_KEY),
}

export const http = axios.create({
  baseURL: `${apiOrigin()}/api/v1`,
  withCredentials: authMode() === 'cookie',
  withXSRFToken: authMode() === 'cookie',
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  timeout: 30_000,
})

let csrfReady: Promise<unknown> | null = null

http.interceptors.request.use(async (config) => {
  config.headers.set('Accept-Language', i18n.resolvedLanguage ?? i18n.language ?? 'ar')
  config.headers.set('X-Device-Id', await deviceId())

  if (authMode() === 'token') {
    const token = await tokenStore.get()
    if (token) config.headers.set('Authorization', `Bearer ${token}`)
  } else if (config.method && config.method.toLowerCase() !== 'get') {
    // Sanctum: fetch the XSRF cookie once before the first state-changing request.
    csrfReady ??= axios.get(`${apiOrigin()}/sanctum/csrf-cookie`, { withCredentials: true })
    await csrfReady
  }

  return config
})

type Listener = (e: ApiError) => void
const unauthenticatedListeners = new Set<Listener>()
export const onUnauthenticated = (fn: Listener) => {
  unauthenticatedListeners.add(fn)
  return () => {
    unauthenticatedListeners.delete(fn)
  }
}

http.interceptors.response.use(
  (r) => r,
  async (error: AxiosError<{ error?: { code: string; message: string; fields?: Record<string, string[]> } }>) => {
    if (!error.response) {
      throw new ApiError(0, 'network_error', i18n.t('errors.network'))
    }

    const body = error.response.data?.error
    const apiError = new ApiError(
      error.response.status,
      body?.code ?? `http_${error.response.status}`,
      body?.message ?? i18n.t('errors.generic'),
      body?.fields ?? {},
      body ? Object.fromEntries(Object.entries(body).filter(([k]) => !['code', 'message', 'fields'].includes(k))) : {},
    )

    if (apiError.status === 419) {
      // The CSRF cookie expired: get a new one and retry once.
      csrfReady = null
      const config = error.config as AxiosRequestConfig & { _retried?: boolean }
      if (config && !config._retried) {
        config._retried = true
        return http.request(config)
      }
    }

    if (apiError.status === 401 && SIGNED_OUT_CODES.includes(apiError.code)) {
      // Signed in on another device, or signed out from elsewhere: say so on the sign-in screen.
      signedOutNotice.set(apiError.message)
    }

    if (apiError.status === 401 || apiError.code === 'account_disabled') {
      unauthenticatedListeners.forEach((fn) => fn(apiError))
    }

    throw apiError
  },
)

export async function get<T>(url: string, params?: Record<string, unknown>): Promise<T> {
  return (await http.get<T>(url, { params })).data
}

export async function post<T>(url: string, data?: unknown, config?: AxiosRequestConfig): Promise<T> {
  return (await http.post<T>(url, data, config)).data
}

export async function put<T>(url: string, data?: unknown): Promise<T> {
  return (await http.put<T>(url, data)).data
}

export async function patch<T>(url: string, data?: unknown): Promise<T> {
  return (await http.patch<T>(url, data)).data
}

export async function del<T>(url: string, data?: unknown): Promise<T> {
  return (await http.delete<T>(url, { data })).data
}
