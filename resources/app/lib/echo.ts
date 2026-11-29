import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { useEffect, useState } from 'react'
import { http } from '@/lib/api'
import type { AppConfig } from '@/lib/types'

/**
 * Reverb (Pusher protocol). Channel authorisation goes through the API client,
 * so it works with the web cookie and with the mobile bearer token alike.
 */
let echo: Echo<'reverb'> | null = null

export function connectEcho(config: AppConfig['realtime']): Echo<'reverb'> {
  if (echo) return echo
  ;(window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher
  echo = new Echo({
    broadcaster: 'reverb',
    key: config.key,
    wsHost: config.host,
    wsPort: config.port,
    wssPort: config.port,
    forceTLS: config.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: (error: Error | null, data: { auth: string; channel_data?: string } | null) => void) => {
        http
          .post('/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
          .then((r) => callback(null, r.data as { auth: string; channel_data?: string }))
          .catch((e) => callback(e, null))
      },
    }),
  })
  return echo
}

export const getEcho = () => echo

export function disconnectEcho() {
  echo?.disconnect()
  echo = null
}

/** 'connected' | 'connecting' | 'unavailable' | ... from pusher-js, for the "reconnecting" banner. */
export function useConnectionState() {
  const [state, setState] = useState<string>('connected')
  useEffect(() => {
    const connection = (echo?.connector as unknown as { pusher?: { connection: { state: string; bind: (e: string, cb: (s: { current: string }) => void) => void; unbind: (e: string) => void } } })?.pusher?.connection
    if (!connection) return
    setState(connection.state)
    connection.bind('state_change', (s) => setState(s.current))
    return () => connection.unbind('state_change')
  }, [])
  return state
}
