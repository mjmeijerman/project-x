<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The second lock behind the account provider: a signed-in session whose account lost its
 * access ends here, on the very next request.
 *
 * The provider already refuses to resolve such a row, so with a real session this
 * middleware rarely has anything to do - but a guard can be told who the user is without
 * asking a provider at all (`actingAs`, a cached user, a long-lived process), and the
 * promise in the spec is about the session, not about how Laravel happened to build it.
 * Both doors are checked, because either session can be open.
 */
final class EnsureAccountIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach (['admin', 'trainee'] as $guard) {
            $user = Auth::guard($guard)->user();

            if ($user === null) {
                continue;
            }

            $revoked = $user->getAttribute('revoked_at') !== null || $user->getAttribute('deleted_at') !== null;

            if (! $revoked) {
                continue;
            }

            Auth::guard($guard)->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $guard === 'admin'
                ? redirect()->route('filament.admin.auth.login')
                : redirect()->route('login');
        }

        return $next($request);
    }
}
