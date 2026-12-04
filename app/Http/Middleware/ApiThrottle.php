<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * The JSON API's budget, counted before anything else happens.
 *
 * Every request is charged to one or two buckets: its address always, and its token when
 * it carries one in the form tokens are issued in. A token is a name, so it gets a minute
 * of its own; an address is shared by everyone behind it, so its budget is smaller. And
 * because a well-formed string that was never issued is free to invent - and would get a
 * fresh token bucket every time - every caller also counts against a ceiling per address,
 * so a flood from one place is never free.
 *
 * Written by hand rather than as `throttle:api` on purpose: a named limiter cannot say
 * "charge this address, and this token as well, and this address again when there is no
 * token", and the framework's throttle is sorted behind authentication anyway, so it would
 * never count a 401 - the cheapest request an attacker can make. Both problems are answered
 * here, and `bootstrap/app.php` puts this class in front of authentication in the framework's
 * priority list so that the order in `routes/api.php` is the order that runs.
 *
 * Keys are hashes of the token, never the token: the token itself does not belong in a cache
 * key that an operator might read out of redis one day.
 */
final readonly class ApiThrottle
{
    /**
     * The window every bucket counts in, in seconds.
     */
    private const SECONDS = 60;

    public function __construct(private RateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $buckets = $this->buckets($request);

        foreach ($buckets as $bucket) {
            if ($this->limiter->tooManyAttempts($bucket['key'], $bucket['limit'])) {
                throw new HttpResponseException($this->refusal($bucket['key'], $bucket['limit']));
            }
        }

        foreach ($buckets as $bucket) {
            $this->limiter->hit($bucket['key'], self::SECONDS);
        }

        $response = $next($request);

        foreach ($buckets as $bucket) {
            $response->headers->add([
                'X-RateLimit-Limit' => (string) $bucket['limit'],
                'X-RateLimit-Remaining' => (string) max(0, $bucket['limit'] - $this->limiter->attempts($bucket['key'])),
            ]);
        }

        return $response;
    }

    /**
     * What this request is charged for.
     *
     * @return list<array{key: string, limit: int}>
     */
    private function buckets(Request $request): array
    {
        $ceiling = (int) config('api.throttle.per_ip_ceiling');

        $buckets = [[
            'key' => 'api:ip:'.$request->ip(),
            'limit' => $ceiling,
        ]];

        $token = $request->bearerToken();

        if ($token !== null && preg_match('/^[0-9]+\|[A-Za-z0-9]+$/', $token) === 1) {
            $buckets[] = [
                'key' => 'api:token:'.hash('sha256', $token),
                'limit' => (int) config('api.throttle.per_token'),
            ];

            return $buckets;
        }

        // No token, or something that is not shaped like one: the address is all there is
        // to count, and it gets the smaller budget. Its own key, so the ceiling and this
        // bucket do not overwrite each other's count.
        $buckets[] = [
            'key' => 'api:ip:'.$request->ip().':anonymous',
            'limit' => (int) config('api.throttle.per_ip'),
        ];

        return $buckets;
    }

    /**
     * The answer when a bucket is empty: the same shape the rest of the API refuses in,
     * plus the two headers that tell a client when to come back.
     */
    private function refusal(string $key, int $limit): JsonResponse
    {
        $retryAfter = max(1, $this->limiter->availableIn($key));

        return new JsonResponse(['message' => 'Too Many Requests.'], 429, [
            'Retry-After' => (string) $retryAfter,
            'X-RateLimit-Limit' => (string) $limit,
            'X-RateLimit-Remaining' => '0',
        ]);
    }
}
