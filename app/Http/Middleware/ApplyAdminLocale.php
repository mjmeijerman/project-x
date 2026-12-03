<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * The language of the admin panel, for one admin.
 *
 * Stored on the admin user, not in a cookie: two admins on the same instance may read
 * two languages, and a cookie is shared by whoever uses that browser. The learner's
 * `vakproef_locale` cookie is deliberately not consulted here - an admin who once chose
 * English as a learner did not ask for an English panel.
 *
 * It runs after authentication (it needs the user) and before the panel renders, which
 * is why it is an auth middleware rather than part of the web group.
 */
final readonly class ApplyAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('admin');
        $locale = $user?->locale;

        if (is_string($locale) && in_array($locale, Locale::SHIPPED, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
