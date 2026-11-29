import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { get } from '@/lib/api'
import { useAppConfig } from '@/lib/app-config'
import { useAuth } from '@/lib/auth'
import { connectEcho } from '@/lib/echo'
import { onResume } from '@/native/lifecycle'

export interface Badges {
  notifications: number
  messages: number
  support_open: number | null
}

/** Unread counts for the navigation. Refreshed by real-time events and when the app comes back. */
export function useBadges() {
  const { user } = useAuth()
  const qc = useQueryClient()
  const config = useAppConfig()
  const badges = useQuery({ queryKey: ['badges'], queryFn: () => get<Badges>('/me/badges'), enabled: !!user, refetchInterval: 120_000 })

  useEffect(() => {
    if (!user || !config.data?.realtime.key) return
    const echo = connectEcho(config.data.realtime)
    const channel = echo.private(`App.Models.User.${user.id}`)
    channel.notification(() => {
      void qc.invalidateQueries({ queryKey: ['badges'] })
      void qc.invalidateQueries({ queryKey: ['notifications'] })
    })
    // One of this account's sign-ins ended: if it was this one, the session check signs us out.
    channel.listen('.sign-in.ended', () => {
      void qc.invalidateQueries({ queryKey: ['me'] })
      void qc.invalidateQueries({ queryKey: ['devices'] })
    })
    const off = onResume(() => void qc.invalidateQueries({ queryKey: ['badges'] }))
    return () => {
      off()
      echo.leave(`App.Models.User.${user.id}`)
    }
  }, [user, config.data, qc])

  return badges.data
}
