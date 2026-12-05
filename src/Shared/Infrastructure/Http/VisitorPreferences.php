<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Http;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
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
 *
 * It runs in two places, and the order is the point (bootstrap/app.php): globally, where it
 * also answers the request that matches no route at all, and again inside the `web` group.
 * A 404 is rendered by the framework outside every group, so a visitor whose own language
 * is English was answered in the instance's default language - while a route that exists
 * and refuses answered correctly, because that one *is* in the group.
 *
 * The two passes see different things: before routing there is no session yet, so the
 * cookie is all the first pass has; the second pass, after StartSession, also reads the
 * session, which is the stronger of the two (a browser that refuses cookies still keeps
 * the visitor's choice for the rest of the visit).
 */
final class VisitorPreferences
{
    public const LOCALE_COOKIE = 'vakproef_locale';

    public const THEME_COOKIE = 'vakproef_theme';

    public const LOCALE_SESSION = 'vakproef.locale';

    public function __construct(private CurrentAppearance $appearance, private Encrypter $encrypter) {}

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
        // No session on the first pass (see the class comment): the cookie is the whole of
        // what a request that matched no route can offer.
        $session = $request->hasSession() ? $request->session()->get(self::LOCALE_SESSION) : null;
        $candidate = is_string($session) ? $session : $this->cookie($request, self::LOCALE_COOKIE);

        return is_string($candidate) && in_array($candidate, Locale::SHIPPED, true) ? $candidate : null;
    }

    private function mode(Request $request): ?string
    {
        $candidate = $this->cookie($request, self::THEME_COOKIE);

        return is_string($candidate) && in_array($candidate, ThemeTokens::DEFAULT_MODES, true) ? $candidate : null;
    }

    /**
     * A cookie's value, unwrapped when nobody has unwrapped it yet.
     *
     * EncryptCookies is the `web` group's middleware, so the first pass - the one that runs on
     * a request that matched no route, before any group - reads the value exactly as the
     * browser sent it: ciphertext, with the cookie's own name carried inside it. The second
     * pass reads it already decrypted. Same two steps the group's middleware takes (decrypt
     * without unserialising, then the name prefix) and the same outcome when the value is not
     * one of ours: it is returned as it was found, and the caller judges it.
     */
    private function cookie(Request $request, string $name): ?string
    {
        $value = $request->cookie($name);

        if (! is_string($value)) {
            return null;
        }

        try {
            $plain = $this->encrypter->decrypt($value, false);
        } catch (DecryptException) {
            return $value;
        }

        if (! is_string($plain) || ! CookieValuePrefix::validate($name, $plain, $this->encrypter->getAllKeys())) {
            // A well-formed payload that belongs to another cookie: not this visitor's choice.
            return null;
        }

        return CookieValuePrefix::remove($plain);
    }
}
