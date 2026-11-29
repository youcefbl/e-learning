/**
 * Token storage. On the web (token mode is only used for testing there) it falls back
 * to localStorage. The mobile build replaces this with a Capacitor secure-storage
 * plugin (Keychain / Keystore) by registering an implementation with setSecureStorage().
 */
export interface SecureStorage {
  get(key: string): Promise<string | null>
  set(key: string, value: string): Promise<void>
  remove(key: string): Promise<void>
}

let impl: SecureStorage = {
  async get(key) {
    return window.localStorage.getItem(key)
  },
  async set(key, value) {
    window.localStorage.setItem(key, value)
  },
  async remove(key) {
    window.localStorage.removeItem(key)
  },
}

export const setSecureStorage = (s: SecureStorage) => {
  impl = s
}

export const secureStorage = {
  get: (k: string) => impl.get(k),
  set: (k: string, v: string) => impl.set(k, v),
  remove: (k: string) => impl.remove(k),
}
