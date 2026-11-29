import { useState } from 'react'
import { ApiError } from '@/lib/api'

/** Tracks submit state and maps API validation errors to fields. */
export function useApiForm() {
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)

  async function submit<T>(fn: () => Promise<T>): Promise<T | undefined> {
    setPending(true)
    setError(null)
    try {
      return await fn()
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'unknown', String(e)))
      return undefined
    } finally {
      setPending(false)
    }
  }

  return {
    pending,
    error,
    submit,
    field: (name: string) => error?.field(name),
    /** Message for the whole form, when it isn't a field error. */
    formError: error && Object.keys(error.fields).length === 0 ? error.message : null,
  }
}
