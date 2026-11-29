import { Languages } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { patch } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import type { Locale, User } from '@/lib/types'

const NAMES: Record<Locale, string> = { ar: 'العربية', fr: 'Français', en: 'English' }

export function LanguageSwitcher({ compact = false }: { compact?: boolean }) {
  const { t, i18n } = useTranslation()
  const { user, setUser } = useAuth()
  const current = (i18n.resolvedLanguage ?? 'ar') as Locale

  const change = async (lng: string) => {
    await i18n.changeLanguage(lng)
    if (user) setUser(await patch<User>('/me', { locale: lng }))
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size={compact ? 'icon' : 'default'} aria-label={t('common.language')}>
          <Languages aria-hidden />
          {!compact && <span>{NAMES[current]}</span>}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuRadioGroup value={current} onValueChange={change}>
          {(Object.keys(NAMES) as Locale[]).map((l) => (
            <DropdownMenuRadioItem key={l} value={l} lang={l} className="min-h-11">
              {NAMES[l]}
            </DropdownMenuRadioItem>
          ))}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}
