import { Monitor, Moon, Sun } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { THEME_MODES, useTheme, type ThemeMode } from '@/lib/theme'
import { cn } from '@/lib/utils'

const ICONS: Record<ThemeMode, typeof Sun> = { system: Monitor, light: Sun, dark: Moon }

/** Icon button with a menu, for headers. */
export function ThemeSwitcher() {
  const { t } = useTranslation()
  const { mode, dark, setMode } = useTheme()
  const Current = dark ? Moon : Sun

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" aria-label={t('theme.title')}>
          <Current aria-hidden />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuRadioGroup value={mode} onValueChange={(v) => setMode(v as ThemeMode)}>
          {THEME_MODES.map((m) => {
            const Icon = ICONS[m]
            return (
              <DropdownMenuRadioItem key={m} value={m} className="min-h-11">
                <Icon aria-hidden />
                {t(`theme.${m}`)}
              </DropdownMenuRadioItem>
            )
          })}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}

/** Three-way segmented choice, for the account page. */
export function ThemePicker() {
  const { t } = useTranslation()
  const { mode, setMode } = useTheme()

  return (
    <section className="flex flex-col gap-3 rounded-lg border bg-card p-5">
      <h2 id="theme-title" className="font-semibold">
        {t('theme.title')}
      </h2>
      <div role="radiogroup" aria-labelledby="theme-title" className="grid grid-cols-3 gap-1 rounded-md bg-muted p-1">
        {THEME_MODES.map((m) => {
          const Icon = ICONS[m]
          return (
            <label
              key={m}
              className={cn(
                'flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-sm px-2 text-sm font-medium text-muted-foreground transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ring',
                mode === m ? 'bg-card text-foreground shadow-sm' : 'hover:text-foreground',
              )}
            >
              <input type="radio" name="theme" value={m} checked={mode === m} onChange={() => setMode(m)} className="sr-only" />
              <Icon aria-hidden className="size-5 shrink-0" />
              <span className="min-w-0 text-center leading-tight">{t(`theme.${m}`)}</span>
            </label>
          )
        })}
      </div>
      <p className="text-sm text-muted-foreground">{t('theme.help')}</p>
    </section>
  )
}
