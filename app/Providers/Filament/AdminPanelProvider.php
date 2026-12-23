<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnsureCurrentAuthRevision;
use App\Services\BrandingService;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(fn (): string => app(BrandingService::class)->publicBranding()['name'])
            ->favicon(fn (): string => app(BrandingService::class)->publicBranding()['favicon_url'])
            ->brandLogo(fn (): View => view('filament.brand'))
            ->brandLogoHeight('2rem')
            // Same shell, font and neutral colors as the user app. See resources/css/admin.css.
            ->topbar(false)
            ->sidebarWidth('16rem')
            ->maxContentWidth(Width::Full)
            ->font('Instrument Sans')
            ->colors([
                'primary' => Color::Neutral,
                'gray' => Color::Neutral,
            ])
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): View => view('filament.theme-sync'))
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): HtmlString => app(Vite::class)('resources/css/admin.css'))
            ->navigationItems([
                NavigationItem::make('API Docs')->url('/docs/api')->icon(Heroicon::OutlinedBookOpen)->sort(91),
            ])
            ->userMenuItems([
                Action::make('account')->label('Account settings')->url('/account/profile')->icon(Heroicon::OutlinedCog6Tooth),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureCurrentAuthRevision::class,
            ]);
    }
}
