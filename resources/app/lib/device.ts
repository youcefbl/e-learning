import { uuid } from '@/lib/uuid'
import { secureStorage } from '@/native/secure-storage'

/**
 * A random id for this browser or phone, sent as X-Device-Id. The server uses it to tell a
 * known device from a new one (one sign-in at a time and the device limit, decision 59).
 * It identifies nothing about the device itself.
 */
const KEY = 'taalim.device-id'
let cached: Promise<string> | null = null

export function deviceId(): Promise<string> {
  cached ??= (async () => {
    const existing = await secureStorage.get(KEY)
    if (existing && /^[A-Za-z0-9_-]{16,64}$/.test(existing)) return existing
    const id = uuid()
    await secureStorage.set(KEY, id)
    return id
  })()
  return cached
}

/** Why this device was signed out, shown once on the sign-in screen. */
const NOTICE_KEY = 'taalim.signed-out'

export const signedOutNotice = {
  set(message: string) {
    window.sessionStorage.setItem(NOTICE_KEY, message)
  },
  take(): string | null {
    const message = window.sessionStorage.getItem(NOTICE_KEY)
    window.sessionStorage.removeItem(NOTICE_KEY)
    return message
  },
}

/** Error codes that mean "this sign-in was ended elsewhere", with a message worth showing. */
export const SIGNED_OUT_CODES = ['signed_in_elsewhere', 'signed_out_everywhere', 'signed_out']
