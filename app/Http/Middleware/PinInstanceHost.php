<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The instance's own name decides where a link points, and a request that arrives under
 * somebody else's name is refused.
 *
 * PW-12: the reset mail and the invitation mail build their link from a route name, and
 * Laravel's URL generator answers with the *request's* root - the Host header. So a
 * `POST /wachtwoord-vergeten` with `Host: evil.attacker.test` mailed a link on
 * `evil.attacker.test`: the recipient clicks a page the attacker owns, hands over the
 * token, and the attacker spends it on the real instance. The request reached us because
 * nginx routes on path, not on name.
 *
 * Two guards, because they fail differently:
 *
 * 1. The root is forced from APP_URL (config('app.url'), unchanged), so nothing a caller
 *    sends can reach a link, a redirect, an asset or a signed URL. This is the fix: the
 *    mail is right even if the second guard is ever loosened.
 * 2. A Host the instance does not own is refused with 400 before a controller runs, so
 *    the same request cannot poison a cache, a log line or a canonical URL either.
 *
 * A name with no dot is accepted: it cannot be a public domain. It is this container or a
 * neighbour on the same docker network (`app`, `web`, `nginx`) - the health checks, the
 * smoke test and the browser journey all talk to the application that way. Names with a
 * dot must be in the allowlist: APP_URL's host, plus anything in APP_TRUSTED_HOSTS for an
 * instance that answers to a second name (`www.`), wildcards included.
 */
final class PinInstanceHost
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        URL::forceRootUrl((string) config('app.url'));

        if (! $this->owns($request->getHost())) {
            abort(Response::HTTP_BAD_REQUEST);
        }

        return $next($request);
    }

    private function owns(string $host): bool
    {
        $host = strtolower($host);

        if (! str_contains($host, '.')) {
            return true;
        }

        // The loopback address an in-container health check uses. It is not a name anybody
        // can route to this instance from outside.
        if (in_array($host, ['127.0.0.1', '::1', '[::1]'], true)) {
            return true;
        }

        foreach ($this->allowed() as $pattern) {
            if (Str::is($pattern, $host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function allowed(): array
    {
        $configured = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        /** @var list<string> $extra */
        $extra = (array) config('app.trusted_hosts', []);

        return $configured === '' ? $extra : [$configured, ...$extra];
    }
}
