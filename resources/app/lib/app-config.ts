import { useQuery } from '@tanstack/react-query'
import { get } from '@/lib/api'
import type { AppConfig } from '@/lib/types'

export const useAppConfig = () =>
  useQuery({ queryKey: ['app-config'], queryFn: () => get<AppConfig>('/app-config'), staleTime: 30 * 60_000 })
