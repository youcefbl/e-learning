/**
 * Back button and resume events. On the web the browser handles history; the mobile
 * build wires @capacitor/app's backButton and resume events through these hooks.
 */
type Listener = () => void

const resumeListeners = new Set<Listener>()

export const onResume = (fn: Listener) => {
  resumeListeners.add(fn)
  return () => {
    resumeListeners.delete(fn)
  }
}

export const emitResume = () => resumeListeners.forEach((fn) => fn())

if (typeof document !== 'undefined') {
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') emitResume()
  })
}
