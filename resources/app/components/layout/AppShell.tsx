import { Bell, ExternalLink, LogOut } from 'lucide-react'
import { NavLink, Outlet, useNavigate } from 'react-router'
import { useTranslation } from 'react-i18next'
import { Logo } from '@/components/common/Logo'
import { LanguageSwitcher } from '@/components/common/LanguageSwitcher'
import { navFor } from '@/components/layout/nav'
import { UserAvatar } from '@/components/common/UserAvatar'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/lib/auth'
import { cn } from '@/lib/utils'
import { apiOrigin } from '@/native/platform'
import { openExternal } from '@/native/external'
import { VerifyEmailBanner } from '@/components/layout/VerifyEmailBanner'
import { useBadges } from '@/hooks/use-badges'

/**
 * Phones: top bar + bottom navigation (safe-area aware).
 * From 1024 px: side navigation, no bottom bar.
 */
export function AppShell() {
  const { t } = useTranslation()
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const items = navFor(user)
  const badges = useBadges()
  const count = (item: (typeof items)[number]) => (item.badge === 'messages' ? (badges?.messages ?? 0) + (badges?.support_open ?? 0) : 0)
  const Dot = ({ n }: { n: number }) =>
    n > 0 ? (
      <span className="grid grid-cols-1 min-w-5 place-items-center rounded-full bg-highlight px-1 text-xs font-semibold leading-5 text-highlight-foreground">
        {n > 99 ? '99+' : n}
        <span className="sr-only"> {t('nav.unread')}</span>
      </span>
    ) : null

  const signOut = async () => {
    await logout()
    navigate('/login', { replace: true })
  }

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_minmax(0,1fr)]">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-card focus:px-4 focus:py-3">
        {t('common.skip_to_content')}
      </a>

      {/* Desktop side navigation */}
      <aside className="sticky top-0 hidden h-dvh flex-col border-e bg-card px-3 py-5 lg:flex">
        <div className="px-3 pb-6">
          <Logo />
        </div>
        <nav aria-label={t('nav.main')} className="flex flex-1 flex-col gap-1">
          {items.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.end}
              className={({ isActive }) =>
                cn(
                  'flex min-h-11 items-center gap-3 rounded-md px-3 font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground',
                  isActive && 'bg-primary-soft text-primary hover:bg-primary-soft hover:text-primary',
                )
              }
            >
              <item.icon aria-hidden className="size-5" strokeWidth={1.75} />
              <span className="flex-1">{t(item.label)}</span>
              <Dot n={count(item)} />
            </NavLink>
          ))}
        </nav>
        <div className="flex flex-col gap-1 border-t pt-4">
          {user?.can_open_admin && (
            <Button variant="ghost" className="justify-start" onClick={() => openExternal(`${apiOrigin()}/admin`)}>
              <ExternalLink aria-hidden />
              {t('nav.admin')}
            </Button>
          )}
          <Button variant="ghost" className="justify-start" onClick={signOut}>
            <LogOut aria-hidden className="rtl:-scale-x-100" />
            {t('auth.logout')}
          </Button>
        </div>
      </aside>

      <div className="flex min-w-0 flex-col">
        <header className="sticky top-0 z-30 border-b bg-background/95 pt-[var(--safe-top)] backdrop-blur supports-[backdrop-filter]:bg-background/80">
          <div className="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 px-4 lg:h-16 lg:px-8">
            <Logo className="lg:invisible" />
            <div className="flex items-center gap-1">
              <LanguageSwitcher compact />
              <NavLink to="/notifications" aria-label={t('notifications.title')} className="relative grid grid-cols-1 size-11 place-items-center rounded-md hover:bg-accent">
                <Bell aria-hidden className="size-5" />
                {(badges?.notifications ?? 0) > 0 && (
                  <span className="absolute end-1 top-1">
                    <Dot n={badges!.notifications} />
                  </span>
                )}
              </NavLink>
              {user && (
                <NavLink to="/account" aria-label={t('nav.account')} className="grid grid-cols-1 size-11 place-items-center rounded-full">
                  <UserAvatar user={user} />
                </NavLink>
              )}
            </div>
          </div>
        </header>

        <VerifyEmailBanner />

        <main id="main" className="mx-auto w-full max-w-6xl flex-1 px-4 pb-[calc(5rem+var(--safe-bottom))] pt-6 md:px-6 lg:px-8 lg:pb-12">
          <Outlet />
        </main>

        {/* Phone and tablet bottom navigation */}
        <nav
          aria-label={t('nav.main')}
          className="fixed inset-x-0 bottom-0 z-30 border-t bg-card pb-[var(--safe-bottom)] lg:hidden"
        >
          <ul className="mx-auto grid max-w-xl grid-cols-5">
            {items.map((item) => (
              <li key={item.to}>
                <NavLink
                  to={item.to}
                  end={item.end}
                  aria-label={item.short && item.short !== item.label ? t(item.label) : undefined}
                  className={({ isActive }) =>
                    cn(
                      'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 text-xs font-medium text-muted-foreground',
                      isActive && 'text-primary',
                    )
                  }
                >
                  {({ isActive }) => (
                    <>
                      <span className="relative">
                        <item.icon aria-hidden className="size-6" strokeWidth={isActive ? 2.25 : 1.75} />
                        {count(item) > 0 && (
                          <span className="absolute -end-2 -top-1">
                            <Dot n={count(item)} />
                          </span>
                        )}
                      </span>
                      <span className="max-w-full truncate">{t(item.short ?? item.label)}</span>
                    </>
                  )}
                </NavLink>
              </li>
            ))}
          </ul>
        </nav>
      </div>
    </div>
  )
}
