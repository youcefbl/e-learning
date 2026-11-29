import { useCallback, useEffect, useRef, useState } from 'react'

export type SaveState = 'idle' | 'pending' | 'saving' | 'saved' | 'error'

/**
 * Collects changes and saves them after `delay` ms without typing. flush() saves now
 * (used before leaving the page). Changes typed while a save runs are kept for the next one.
 */
export function useAutosave<T extends object>(save: (changes: Partial<T>) => Promise<unknown>, delay = 1200) {
  const [state, setState] = useState<SaveState>('idle')
  const queued = useRef<Partial<T>>({})
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const running = useRef<Promise<unknown> | null>(null)

  const flush = useCallback(async () => {
    if (timer.current) clearTimeout(timer.current)
    timer.current = null
    if (running.current) await running.current
    const changes = queued.current
    if (Object.keys(changes).length === 0) return
    queued.current = {}
    setState('saving')
    running.current = save(changes)
      .then(() => setState(Object.keys(queued.current).length ? 'pending' : 'saved'))
      .catch(() => {
        queued.current = { ...changes, ...queued.current }
        setState('error')
      })
      .finally(() => {
        running.current = null
      })
    await running.current
  }, [save])

  const change = useCallback(
    (changes: Partial<T>, immediate = false) => {
      queued.current = { ...queued.current, ...changes }
      setState('pending')
      if (timer.current) clearTimeout(timer.current)
      if (immediate) void flush()
      else timer.current = setTimeout(() => void flush(), delay)
    },
    [delay, flush],
  )

  useEffect(() => {
    const warn = (e: BeforeUnloadEvent) => {
      if (Object.keys(queued.current).length) e.preventDefault()
    }
    window.addEventListener('beforeunload', warn)
    return () => {
      window.removeEventListener('beforeunload', warn)
      void flush()
    }
  }, [flush])

  return { state, change, flush }
}
