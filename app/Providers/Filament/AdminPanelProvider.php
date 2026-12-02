<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use Credentia\Shared\Domain\Theme\ThemeTokens;
use Credentia\Shared\Infrastructure\Theme\PublicLogo;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The one panel, at /admin, on the `admin` guard.
 *
 * No tenancy in the panel: the isolation between customers is the deployment
 * (ADR-0004), so there is no tenant switcher to build and none to get wrong. The
 * colours come from the same token set the learner shell renders, which is what
 * makes the admin look like the instance it belongs to.
 */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        /** @var ThemeTokens $theme */
        $theme = $this->app->make(ThemeTokens::class);
        /** @var PublicLogo $logo */
        $logo = $this->app->make(PublicLogo::class);

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->authGuard('admin')
            ->brandName($theme->brand)
            ->brandLogo(fn (): ?string => $logo->url($theme->logo))
            ->colors([
                'primary' => Color::hex($theme->primary),
                'success' => Color::hex($theme->success),
                'warning' => Color::hex($theme->warning),
                'danger' => Color::hex($theme->danger),
                'gray' => Color::Slate,
            ])
            ->darkMode($theme->mode === 'dark')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
