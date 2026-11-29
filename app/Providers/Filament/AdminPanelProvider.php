<?php

namespace App\Providers\Filament;

use App\Filament\NavGroup;
use App\Filament\Support\LocalAvatarProvider;
use App\Filament\Widgets\KpiOverview;
use App\Filament\Widgets\NeedsAttention;
use App\Filament\Widgets\RevenueChart;
use App\Http\Middleware\EnsureCurrentSignIn;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\SetAdminLocale;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Back office for admins and office staff. Teachers and students use /app. */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            // Same authenticator secret as the app (stored in Fortify's columns, see User).
            ->multiFactorAuthentication([
                AppAuthentication::make(),
            ])
            ->requiresMultiFactorAuthentication(fn () => (bool) config('taalim.require_back_office_2fa'))
            ->brandName(fn () => setting('site.name'))
            ->favicon(asset('favicon.svg'))
            ->colors([
                // Hand-made teal scale around the brand colour (600 = #0d6e6e, 400 = the dark theme's
                // primary): Filament's generated scale put the brand colour at 800 and made buttons
                // and links fail WCAG AA contrast in both themes.
                'primary' => array_map(Color::convertToOklch(...), [
                    50 => '#eef7f6', 100 => '#d5ecea', 200 => '#aad8d4', 300 => '#7cc2bd', 400 => '#4fb3ad',
                    500 => '#127a77', 600 => '#0d6e6e', 700 => '#0a5959', 800 => '#0b4848', 900 => '#0c3b3b', 950 => '#062323',
                ]),
                'gray' => Color::Slate,
            ])
            // Self-hosted (built by Vite): no request to a font CDN.
            ->font('IBM Plex Sans Arabic', url: fn () => Vite::asset('resources/css/fonts/plex.css'), provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultAvatarProvider(LocalAvatarProvider::class)
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->navigationGroups(collect(NavGroup::cases())->mapWithKeys(fn (NavGroup $group) => [
                $group->name => NavigationGroup::make()
                    ->label(fn () => $group->getLabel())
                    ->collapsed($group === NavGroup::Administration),
            ])->all())
            ->userMenuItems($this->localeMenuItems())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([NeedsAttention::class, KpiOverview::class, RevenueChart::class])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                SetAdminLocale::class,
                NoStore::class,
                DispatchServingFilamentEvent::class,
            ], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
                // Signed out from another device or by an admin: back to the sign-in page.
                EnsureCurrentSignIn::class,
            ]);
    }

    /** @return array<Action> */
    protected function localeMenuItems(): array
    {
        return collect(config('taalim.locales'))
            ->map(fn (array $locale, string $code) => Action::make("locale-{$code}")
                ->label($locale['name'])
                ->icon('heroicon-o-language')
                ->url(fn () => route('admin.locale', $code))
                ->visible(fn () => app()->getLocale() !== $code))
            ->values()
            ->all();
    }
}
