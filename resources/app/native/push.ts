/**
 * Push notifications. On the web this does nothing (in-app notifications only).
 * The mobile build registers @capacitor/push-notifications here and reports the
 * token with PUT /auth/devices/current.
 */
export interface PushAdapter {
  register(): Promise<string | null>
}

let adapter: PushAdapter = { register: async () => null }

export const setPushAdapter = (a: PushAdapter) => {
  adapter = a
}

export const registerPush = () => adapter.register()
