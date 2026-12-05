<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The JSON API answers in JSON, whoever is calling and whatever they sent (PW-05).
 *
 * The API lives at the root of this instance (/enrollments, not /api/enrollments), so the
 * framework cannot see from the path that these routes are an API: a caller who forgot
 * `Accept: application/json` was answered with a 302 to /login - the web's answer to
 * "who are you", handed to a script, which follows it and gets an HTML form. A machine
 * reading that concludes the endpoint moved.
 *
 * The header is set here, before authentication runs, so the 401 that follows is the
 * framework's own JSON 401 and not a second implementation of it. Nothing else is
 * touched: a caller who did send Accept keeps it, and the web routes keep their redirect.
 */
final readonly class ForceJsonResponse
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
