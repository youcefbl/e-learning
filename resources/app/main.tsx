import '@/styles/app.css'
import '@/lib/i18n'
import '@/lib/theme'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Toaster } from 'sonner'
import App from '@/App'
import { AuthProvider } from '@/lib/auth'
import { UpdateRequired } from '@/components/common/UpdateRequired'
import { shouldRetry } from '@/lib/api'
import { useTheme } from '@/lib/theme'

const queryClient = new QueryClient({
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
