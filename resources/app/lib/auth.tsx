import { useQuery, useQueryClient } from '@tanstack/react-query'
import { createContext, useCallback, useContext, useEffect, useMemo, type ReactNode } from 'react'
import { get, onUnauthenticated, post, shouldRetry, tokenStore } from '@/lib/api'
import { signedOutNotice } from '@/lib/device'
import i18n from '@/lib/i18n'
import type { LoginResult, User } from '@/lib/types'
import { authMode, platform } from '@/native/platform'

interface AuthState {
  user: User | null
  loading: boolean
  /** The session could not be checked (offline, server busy): unknown, not signed out. */
  failed: boolean
  retry(): void
  login(email: string, password: string, remember?: boolean): Promise<LoginResult>
  twoFactor(challenge: string, code: { code?: string; recovery_code?: string }): Promise<User>
  register(input: RegisterInput): Promise<User>
  logout(): Promise<void>
  setUser(user: User): void
}

export interface RegisterInput {
  name: string
  email: string
  phone?: string
  password: string
  password_confirmation: string
  /** Cloudflare Turnstile token, when the bot check is on. */
  turnstile_token?: string | null
}

const AuthContext = createContext<AuthState | null>(null)

const deviceFields = () => ({
  device_name: `${platform() === 'web' ? 'Browser' : platform()} · ${navigator.userAgent.slice(0, 60)}`,
  platform: platform(),
  app_version: import.meta.env.VITE_APP_VERSION ?? null,
})

export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient()

  const me = useQuery({
    queryKey: ['me'],
    queryFn: async () => {
      if (authMode() === 'token' && !(await tokenStore.get())) return null
      // Always 200 ({user: null} for guests), so signed-out visits log no errors.
      const res = await get<{ user: User | null; signed_out?: { code: string; message: string } | null }>('/auth/session')
      if (!res.user && res.signed_out) {
        signedOutNotice.set(res.signed_out.message)
        await tokenStore.clear()
      }
      return res.user
    },
    staleTime: 5 * 60_000,
    retry: shouldRetry,
  })

  const setUser = useCallback(
    (user: User | null) => {
      qc.setQueryData(['me'], user)
      if (user?.locale && user.locale !== i18n.resolvedLanguage) void i18n.changeLanguage(user.locale)
    },
    [qc],
  )

  useEffect(
    () =>
      onUnauthenticated(() => {
        void tokenStore.clear()
        qc.setQueryData(['me'], null)
      }),
    [qc],
  )

  useEffect(() => {
    if (me.data?.locale && me.data.locale !== i18n.resolvedLanguage) void i18n.changeLanguage(me.data.locale)
  }, [me.data?.locale])

  const finish = useCallback(
    async (res: { user: User; token?: string }) => {
      if (res.token) await tokenStore.set(res.token)
      setUser(res.user)
      return res.user
    },
    [setUser],
  )

  const value = useMemo<AuthState>(
    () => ({
      user: me.data ?? null,
      loading: me.isPending,
      // Only when nothing is known yet; a failed background refresh keeps the last answer.
      failed: me.isError && me.data === undefined,
      retry: () => void me.refetch(),
      setUser,
      async login(email, password, remember = false) {
        const res =
          authMode() === 'token'
            ? await post<LoginResult>('/auth/token', { email, password, ...deviceFields() })
            : await post<LoginResult>('/auth/login', { email, password, remember })
        if (!res.two_factor) await finish(res)
        return res
      },
      async twoFactor(challenge, code) {
        return finish(await post<{ user: User; token?: string }>('/auth/two-factor', { challenge, ...code }))
      },
      async register(input) {
        const body = { ...input, locale: i18n.resolvedLanguage, ...(authMode() === 'token' ? { mode: 'token', ...deviceFields() } : {}) }
        return finish(await post<{ user: User; token?: string }>('/auth/register', body))
      },
      async logout() {
        try {
          await post('/auth/logout')
        } finally {
          await tokenStore.clear()
          qc.clear()
          qc.setQueryData(['me'], null)
        }
      },
    }),
    [me.data, me.isPending, me.isError, me.refetch, finish, qc, setUser],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider')
  return ctx
}

export const hasRole = (user: User | null, ...roles: User['roles']) => !!user && roles.some((r) => user.roles.includes(r))
