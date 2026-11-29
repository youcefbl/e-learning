import '@/styles/app.css'
import '@/lib/i18n'
import '@/lib/theme'
import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { toast, Toaster } from 'sonner'
import App from '@/App'
import { AuthProvider } from '@/lib/auth'
import { UpdateRequired } from '@/components/common/UpdateRequired'
import { ApiError, shouldRetry } from '@/lib/api'
import { isNative } from '@/native/platform'
import { useTheme } from '@/lib/theme'

/**
 * Back-office accounts without two-step verification are refused by the API (production rule):
 * take them to the page where they set it up instead of showing an error.
 */
function onApiError(e: unknown) {
  if (!(e instanceof ApiError) || e.code !== 'two_factor_setup_required') return
  const base = isNative() || import.meta.env.VITE_MOBILE === '1' ? '' : '/app'
  const target = `${base}/account/security`
  // The server's message is already in the user's language.
  toast.warning(e.message, { id: 'two-factor-required', duration: 10_000 })
  if (window.location.pathname === target) return
  window.history.pushState({}, '', target)
  window.dispatchEvent(new PopStateEvent('popstate'))
}

const queryClient = new QueryClient({
  queryCache: new QueryCache({ onError: onApiError }),
  mutationCache: new MutationCache({ onError: onApiError }),
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      refetchOnWindowFocus: false,
      retry: shouldRetry,
    },
  },
})

function Toasts() {
  const { dark } = useTheme()
  return <Toaster theme={dark ? 'dark' : 'light'} position="bottom-center" offset="calc(5rem + var(--safe-bottom))" />
}

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <UpdateRequired>
          <App />
        </UpdateRequired>
        <Toasts />
      </AuthProvider>
    </QueryClientProvider>
  </StrictMode>,
)
