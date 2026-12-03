<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * The language and the light/dark choice of one visitor, for the public shell only.
 *
 * Cookies, not localStorage: the value has to be readable on the server, otherwise
 * the first paint is the wrong palette and the page flashes white before javascript
 * corrects it. A cookie also survives a page that reaches the instance's cache, and
 * no part of the shell needs javascript to work.
 *
 * The session is written too, so a visitor whose browser refuses cookies still keeps
 * their choice for the rest of the visit.
 *
 * The panel is deliberately not in this middleware's path: an admin's own language
 * and mode belong to the panel (Filament stores those itself), and a learner's cookie
 * must not change what the admin sees.
 */
final class VisitorPreferences
{
    public const LOCALE_COOKIE = 'vakproef_locale';

    public const THEME_COOKIE = 'vakproef_theme';

    public const LOCALE_SESSION = 'vakproef.locale';

    public function __construct(private CurrentAppearance $appearance) {}

    public function handle(Request $request, Closure $next): Response
    {
        // The panel is not the shell. Filament routes are part of the web group, so
        // without this an admin who once chose English as a learner would find their
        // own panel in English, and their light panel would be painted dark.
        if ($request->routeIs('filament.*')) {
            return $next($request);
        }

        $locale = $this->locale($request);

        if ($locale !== null) {
            app()->setLocale($locale);
        }

        $mode = $this->mode($request);
        $tokens = $this->appearance->tokens();

        View::share('visitorMode', $mode);

        // Whether the page follows the operating system: the visitor chose it, or chose
        // nothing and the instance's own default is "system". The stylesheet needs this
        // to know whether to render the prefers-color-scheme block at all.
        View::share('followOs', $mode === 'system' || ($mode === null && $tokens->followsSystem()));

        return $next($request);
    }

    private function locale(Request $request): ?string
    {
        $session = $request->session()->get(self::LOCALE_SESSION);
        $candidate = is_string($session) ? $session : $request->cookie(self::LOCALE_COOKIE);

        return is_string($candidate) && in_array($candidate, Locale::SHIPPED, true) ? $candidate : null;
    }

    private function mode(Request $request): ?string
    {
        $candidate = $request->cookie(self::THEME_COOKIE);

        return is_string($candidate) && in_array($candidate, ThemeTokens::DEFAULT_MODES, true) ? $candidate : null;
    }
}
