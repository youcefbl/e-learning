import '@/styles/app.css'
import '@/lib/i18n'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Toaster } from 'sonner'
import App from '@/App'
import { AuthProvider } from '@/lib/auth'
import { UpdateRequired } from '@/components/common/UpdateRequired'
import { ApiError } from '@/lib/api'

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      refetchOnWindowFocus: false,
      retry: (count, error) => !(error instanceof ApiError && error.status >= 400 && error.status < 500) && count < 2,
    },
  },
})

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <UpdateRequired>
          <App />
        </UpdateRequired>
        <Toaster position="bottom-center" offset="calc(5rem + var(--safe-bottom))" />
      </AuthProvider>
    </QueryClientProvider>
  </StrictMode>,
)
