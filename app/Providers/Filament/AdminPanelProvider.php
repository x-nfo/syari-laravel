<?php

namespace App\Providers\Filament;

use App\Filament\Auth\AdminLogin;
use App\Models\SiteSetting;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName('Karima Syari')
            ->brandLogo(fn (): string|Htmlable => SiteSetting::current()->logoUrl() ?? view('filament.brand.logo'))
            ->darkModeBrandLogo(fn (): ?string => SiteSetting::current()->logoWhiteUrl())
            ->brandLogoHeight('2rem')
            ->favicon(static function (): string {
                try {
                    if (! Schema::hasTable('site_settings')) {
                        return SiteSetting::faviconFallbackUrl();
                    }

                    return SiteSetting::current()->faviconUrl();
                } catch (\Throwable) {
                    return SiteSetting::faviconFallbackUrl();
                }
            })
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => view('filament.brand.auth-logo'))
            ->login(AdminLogin::class)
            ->authGuard('web')
            ->authPasswordBroker('staff')
            ->passwordReset()
            ->profile()
            ->colors([
                'primary' => [
                    50 => '#f8fafc',
                    100 => '#f1f5f9',
                    200 => '#e2e8f0',
                    300 => '#cbd5e1',
                    400 => '#94a3b8',
                    500 => '#334155',
                    600 => '#0f172a',
                    700 => '#0b1220',
                    800 => '#080d17',
                    900 => '#05090f',
                    950 => '#020409',
                ],
                'gray' => Color::Slate,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Red,
                'info' => Color::Sky,
            ])
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->navigationGroups([
                NavigationGroup::make('Penjualan'),
                NavigationGroup::make('Laporan'),
                NavigationGroup::make('Katalog'),
                NavigationGroup::make('Pelanggan & Interaksi'),
                NavigationGroup::make('Tampilan & Konten'),
                NavigationGroup::make('Pengaturan'),
                NavigationGroup::make('Akses & Keamanan'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                // Runs after Authenticate so the default guard is the staff realm.
                AuthenticateSession::class,
            ]);
    }
}
