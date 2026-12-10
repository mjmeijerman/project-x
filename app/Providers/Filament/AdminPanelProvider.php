<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\AppearanceSettings;
use App\Http\Middleware\AdminPanelAuthenticate;
use App\Http\Middleware\ApplyAdminLocale;
use App\Http\Middleware\RequireTwoFactor;
use App\Support\InitialsAvatarProvider;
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

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->authGuard('admin')
            // Every brand value is a *closure*, resolved when the panel renders, not when
            // it is configured. That is what makes an uploaded logo and a saved colour
            // appear on the next page: a value captured at boot would survive in a
            // long-lived worker until it restarted, which is the defect this replaces.
            ->brandName(fn (): string => app(CurrentAppearance::class)->tokens()->brand)
            ->brandLogo(fn (): ?string => app(PublicLogo::class)->url(app(CurrentAppearance::class)->tokens()->logo))
            // Not a height: the *name* of the token that holds it. Filament writes whatever
            // this returns onto the logo `<img>` as an inline style while the layout renders,
            // and a Livewire save never re-renders the layout - so a pixel value copied here
            // was the operator's "hoogte van het logo pas na refresh": the block moved and the
            // image kept its height. A `var()` written once resolves against the token block on
            // every paint, and the block a save replaces is that same block. The token is in
            // that block and nowhere else (ThemeTokens::sharedVariables), so the two cannot
            // disagree.
            ->brandLogoHeight('var(--vakproef-logo-height)')
            // The avatar, drawn here instead of fetched from ui-avatars.com: Filament's own
            // provider answers a URL there, and the policy the middleware sets allows
            // `img-src 'self' data: blob:` - so a third-party URL is a broken image, and
            // naming it in the policy would post every admin's name to it on every render.
            // See InitialsAvatarProvider: the class needs no closure, it reads the brand
            // colour per render itself, but it sits here, with the other brand values,
            // because it is one of them.
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // The panel's own tab icon is the same one the pages emit, in the same three
            // states: an uploaded favicon, else the logo's square rendition, else the
            // shipped icon. A panel that shows a different icon than the site is a second
            // truth about the brand. It is rendered by our own head block (panel-icons)
            // rather than by `->favicon()`, because Filament draws that link from the
            // layout: one file, one href, frozen at whatever the first render saw. The
            // block is the list every page links, and a save can hand the open page a new
            // one (AppearanceSettings::reemit).
            // `colors()` is not where the panel's palette is *decided* any more: the token
            // block emits the same ten shades per colour, and `panel-palette` points
            // Filament's variables at them, so a save that replaces the block moves every
            // button without a reload. What is kept here is the palette Filament reads in
            // PHP - its contrast-aware components pick a shade from it and write the value
            // inline, so handing it a constant would paint those components in the shipped
            // colours. Same generator, same hue, one block that the browser re-reads.
            ->colors(fn (): array => [
                'primary' => Color::hex(app(CurrentAppearance::class)->tokens()->primary),
                'success' => Color::hex(app(CurrentAppearance::class)->tokens()->success),
                'warning' => Color::hex(app(CurrentAppearance::class)->tokens()->warning),
                'danger' => Color::hex(app(CurrentAppearance::class)->tokens()->danger),
                'gray' => Color::Slate,
            ])
            ->darkMode(true)
            // The instance's default mode is a token, so the panel starts in it: an admin
            // who chose "light" for their instance does not get a dark panel because their
            // laptop is dark. Filament's own switch still overrides it per admin, and our
            // tokens follow that switch because they answer to the `.dark` class.
            // The panel follows the same three-way rule as the shell: "system" is a real
            // choice (the admin's device decides), not a missing one, and an instance that
            // pinned light stays light on a dark laptop.
            ->defaultThemeMode(match ($theme->mode) {
                'dark' => ThemeMode::Dark,
                'light' => ThemeMode::Light,
                default => ThemeMode::System,
            })
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                // Resolved when the head renders, not when the panel was configured: a
                // long-lived worker must not keep serving the tokens it booted with.
                //
                // The element carries an id so a page that is already open can be handed
                // the new block after Save (AppearanceSettings::reemit): a Livewire
                // action re-renders the component, never the layout, and a token set the
                // page cannot re-read is a save that needs F5.
                //
                // `filament` adds the panel's colour scale to this block, which is what
                // makes the panel's buttons follow a saved brand colour without a reload.
                static fn (): string => view('components.theme-tokens', [
                    'tokens' => app(CurrentAppearance::class)->tokens(),
                    'media' => false,
                    'id' => AppearanceSettings::TOKENS_ELEMENT,
                    'filament' => true,
                ])->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                // The tab icon, from the same list every page in the instance links.
                static fn (): string => view('filament.panel-icons')->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                // Filament's colour variables, pointed at the token block above. After its
                // own `:root` block, because source order decides between two declarations
                // of `--primary-600`.
                static fn (): string => view('filament.panel-palette')->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                // The rounding token, before the density rule that spends tokens of its
                // own: the panel's radius scale is derived from it here, so every box
                // Filament draws follows one saved value.
                static fn (): string => view('filament.panel-radius')->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                // The density token's one rule in the panel: a stored-but-unread setting is
                // a control that lies. It names no value itself, only the elements that
                // spend the token the head already renders.
                static fn (): string => view('filament.density')->render(),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                // Two small forms in the top bar: the language is stored per admin, so it
                // belongs next to the account, not in the page being edited.
                static fn (): string => view('filament.locale-switch')->render(),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                // The instance's name, under the logo. Filament drops the name when a
                // panel has a logo, so an instance with a wordmark had no name on its own
                // admin page; this hook is the only place the top bar lends to it.
                static fn (): string => view('filament.panel-brand-name')->render(),
            )
            ->renderHook(
                PanelsRenderHook::FOOTER,
                // Who built this, on every panel page - the signed-in screens and the
                // login form both, because Filament renders this hook in `layout/index`
                // and in `layout/simple`. Registered once here instead of on each page:
                // a page that forgets it is a page that credits nobody.
                static fn (): string => view('filament.panel-credit')->render(),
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
                // The admin's own language, as early as a session exists: the panel
                // resolves names while it sets itself up, so "later" would be "the
                // sidebar is one language behind".
                ApplyAdminLocale::class,
            ])
            ->authMiddleware([
                // Not Filament's own: a trainee session gets 403 here instead of a
                // login form it can never pass.
                AdminPanelAuthenticate::class,
                // And the second factor, after the account is known: a panel session
                // that has not passed it is not a session (it is sent to the challenge
                // with nothing but a pending id in the cookie).
                RequireTwoFactor::class,
            ]);
    }
}
