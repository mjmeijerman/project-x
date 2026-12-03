<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Http\Middleware\AdminPanelAuthenticate;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

/**
 * The one panel, at /admin, on the `admin` guard.
 *
 * No tenancy in the panel: the isolation between customers is the deployment
 * (ADR-0004), so there is no tenant switcher to build and none to get wrong. The
 * colours come from the same token set the learner shell renders — the saved
 * appearance row, or the shipped THEME_* values when nobody saved one — which is
 * what makes the admin look like the instance it belongs to.
 *
 * Dark mode is Filament's own switch (it stores the choice per browser and toggles
 * the `dark` class on the document), and the token stylesheet in the head answers it:
 * the palette changes with the panel instead of behind it. The panel does not get the
 * `prefers-color-scheme` rule the public shell has, because Filament already decided
 * the mode: an admin who explicitly chose light on a dark machine must get light.
 */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        /** @var ThemeTokens $theme */
        $theme = $this->app->make(CurrentAppearance::class)->tokens();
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
            ->darkMode(true)
            // The instance's default mode is a token, so the panel starts in it: an admin
            // who chose "light" for their instance does not get a dark panel because their
            // laptop is dark. Filament's own switch still overrides it per admin, and our
            // tokens follow that switch because they answer to the `.dark` class.
            ->defaultThemeMode($theme->mode === 'dark' ? ThemeMode::Dark : ThemeMode::Light)
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                // Resolved when the head renders, not when the panel was configured: a
                // long-lived worker must not keep serving the tokens it booted with.
                static fn (): string => view('components.theme-tokens', [
                    'tokens' => app(CurrentAppearance::class)->tokens(),
                    'media' => false,
                ])->render(),
            )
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
                // Not Filament's own: a trainee session gets 403 here instead of a
                // login form it can never pass.
                AdminPanelAuthenticate::class,
            ]);
    }
}
