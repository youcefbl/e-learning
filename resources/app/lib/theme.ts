import { useSyncExternalStore } from 'react'

/**
 * Light / dark / system theme, kept per device. The key is the one Filament uses, so the
 * app, the public site and the back office share one choice. An inline script in the page
 * head (resources/views/partials/theme.blade.php, resources/app/index.html) applies it
 * before the first paint; this module keeps it in sync afterwards.
 */
export type ThemeMode = 'light' | 'dark' | 'system'
export const THEME_MODES: ThemeMode[] = ['system', 'light', 'dark']

const KEY = 'filament:theme:mode'
const media = window.matchMedia('(prefers-color-scheme: dark)')
const listeners = new Set<() => void>()

function read(): ThemeMode {
  try {
    const v = localStorage.getItem(KEY)
    return v === 'light' || v === 'dark' ? v : 'system'
  } catch {
    return 'system'
  }
}

let mode = read()

export const isDark = (m: ThemeMode = mode) => m === 'dark' || (m === 'system' && media.matches)

function apply() {
  const dark = isDark()
  document.documentElement.classList.toggle('dark', dark)
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#1a1d21' : '#0d6e6e')
  listeners.forEach((l) => l())
}

export function setThemeMode(next: ThemeMode) {
  mode = next
  try {
    localStorage.setItem(KEY, next)
  } catch {
    // Private mode: the choice lasts for this page only.
  }
  apply()
}

media.addEventListener('change', apply)
window.addEventListener('storage', (e) => {
  if (e.key !== KEY) return
  mode = read()
  apply()
})
apply()

const subscribe = (l: () => void) => {
  listeners.add(l)
  return () => listeners.delete(l)
}

/** The chosen mode and whether the page is dark right now. */
export function useTheme() {
  const m = useSyncExternalStore(subscribe, () => mode)
  const dark = useSyncExternalStore(subscribe, () => isDark())
  return { mode: m, dark, setMode: setThemeMode }
}
