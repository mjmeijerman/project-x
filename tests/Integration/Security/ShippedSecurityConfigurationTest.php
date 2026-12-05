<?php

declare(strict_types=1);

use App\Http\Middleware\PinInstanceHost;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/*
 * PW-03, PW-11 and PW-19: what ships, not what the code does on a laptop.
 *
 * These three findings are all the same shape - the application would behave correctly if
 * it were configured and deployed the way this repository says it is - so the assertion
 * that catches a regression has to be about the artefact: the compose file that boots
 * production, the nginx config that terminates TLS, and the middleware stack that has to
 * be in front of every request for any of it to matter.
 *
 * A review reads these three files; a test that reads them fails the day a line disappears.
 */

function shipped(string $path): string
{
    $full = dirname(__DIR__, 3).'/'.$path;

    expect(file_exists($full))->toBeTrue("missing deploy material: {$path}");

    return (string) file_get_contents($full);
}

it('puts the proxy, the pinned host and the headers in front of every request, in that order', function (): void {
    /** @var Kernel $kernel */
    $kernel = app(Kernel::class);

    /** @var list<string> $global */
    $global = $kernel->getGlobalMiddleware();

    $positionOf = static function (string $class) use ($global): int {
        $index = array_search($class, $global, true);

        // The cast is only reached when the expectation passes; on a miss the test fails
        // with the class name rather than comparing positions of something absent.
        expect($index)->not->toBeFalse();

        return (int) $index;
    };

    $proxy = $positionOf(TrustProxies::class);
    $host = $positionOf(PinInstanceHost::class);
    $headers = $positionOf(SecurityHeaders::class);

    // Trust runs before the headers are decided (or isSecure() lies), and the pin runs
    // before anything builds a URL. The headers are appended, so they sit outside the
    // route group and inside the proxy middleware.
    expect($host)->toBeLessThan($proxy)
        ->and($proxy)->toBeLessThan($headers);

    // Exactly one proxy middleware, and it is the framework's: a second copy would reset
    // the list the first one read.
    expect(array_keys($global, TrustProxies::class, true))->toBe([$proxy]);
});

it('reads the trusted proxies and the extra host names from the environment', function (): void {
    // Both keys exist even when nothing is configured: an instance that forgets them
    // trusts no header and answers to APP_URL's name only, which is the safe failure.
    expect(config('trustedproxy.proxies'))->toBeArray()
        ->and(config('app.trusted_hosts'))->toBeArray();

    $previous = [$_ENV['TRUSTED_PROXIES'] ?? null, $_ENV['APP_TRUSTED_HOSTS'] ?? null];

    $_ENV['TRUSTED_PROXIES'] = '10.0.0.1, 10.0.0.2';
    $_SERVER['TRUSTED_PROXIES'] = '10.0.0.1, 10.0.0.2';
    $_ENV['APP_TRUSTED_HOSTS'] = 'WWW.Vakproef.test';
    $_SERVER['APP_TRUSTED_HOSTS'] = 'WWW.Vakproef.test';

    try {
        /** @var array{proxies: list<string>|string} $proxyConfig */
        $proxyConfig = require dirname(__DIR__, 3).'/config/trustedproxy.php';

        /** @var array{trusted_hosts: list<string>} $appConfig */
        $appConfig = require dirname(__DIR__, 3).'/config/app.php';

        expect($proxyConfig['proxies'])->toBe(['10.0.0.1', '10.0.0.2'])
            // lowercased: a Host header is compared case-insensitively
            ->and($appConfig['trusted_hosts'])->toBe(['www.vakproef.test']);

        // `*` has to stay a string: the middleware reads the string as "trust the peer
        // that called me", and an array as addresses to validate, which `*` is not.
        $_ENV['TRUSTED_PROXIES'] = '*';
        $_SERVER['TRUSTED_PROXIES'] = '*';

        /** @var array{proxies: list<string>|string} $wildcard */
        $wildcard = require dirname(__DIR__, 3).'/config/trustedproxy.php';

        expect($wildcard['proxies'])->toBe('*');
    } finally {
        foreach (['TRUSTED_PROXIES' => $previous[0], 'APP_TRUSTED_HOSTS' => $previous[1]] as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
});

it('runs the shipped image with debug off and TLS visible to the application', function (): void {
    $compose = shipped('deploy/docker-compose.prod.yml');

    // PW-19: every request in production answers without a stack trace. The value is a
    // string on purpose - compose passes numbers through as numbers and Laravel reads
    // APP_DEBUG with filter_var.
    expect($compose)->toContain('APP_DEBUG: "false"')
        ->toContain('APP_ENV: production');

    // The services all inherit that block; a service that stops inheriting it would ship
    // debug on again.
    expect($compose)->toContain('x-prod: &prod')
        ->toContain('<<: *prod');

    // PW-03, the two settings that make `Secure` and HSTS possible at all.
    expect($compose)->toContain('SESSION_SECURE_COOKIE: "true"')
        ->toContain('TRUSTED_PROXIES: "*"')
        ->toContain('APP_URL:');

    // And the same two, documented where an operator fills them in.
    $env = shipped('.env.example');

    expect($env)->toContain('SESSION_SECURE_COOKIE=')
        ->toContain('TRUSTED_PROXIES=')
        ->toContain('APP_TRUSTED_HOSTS');
});

it('hides the server version and sends exactly one nosniff and one HSTS at the edge', function (): void {
    $nginx = shipped('deploy/nginx.conf');

    // PW-11: the banner named the build.
    expect($nginx)->toContain('server_tokens off;');

    // PW-03: HSTS at the edge, where it also reaches the files that never touch PHP.
    expect($nginx)->toContain('Strict-Transport-Security')
        ->toContain('max-age=31536000')
        ->toContain('includeSubDomains');

    // PW-11: the doubled header PW-11 found on /brand/* - the FastCGI copy is dropped and
    // the server block sends one.
    expect($nginx)->toContain('fastcgi_hide_header X-Content-Type-Options;')
        ->toContain('fastcgi_hide_header Strict-Transport-Security;');
});

it('refuses a foreign host instead of answering under it', function (): void {
    config(['app.url' => 'https://vakproef.test']);

    $response = $this->get('https://evil.attacker.test/up', ['Accept' => 'text/html']);

    $response->assertStatus(Response::HTTP_BAD_REQUEST);

    // Not a redirect, not a 404: the request was addressed to a name this instance does
    // not answer to, and the answer says so without rendering the page.
    expect(strtolower((string) $response->headers->get('Content-Type')))->toBe('text/html; charset=utf-8');

    // The same request under the configured name is served.
    $this->get('https://vakproef.test/up')->assertOk();

    // And every URL the request generates is on the configured host, never on the header's:
    // a redirect, a link in a body, a signed URL. The request's own root still says `web`;
    // the generator - the only thing that writes a URL - does not.
    expect(URL::to('/'))->toBe('https://vakproef.test')
        ->and(URL::route('login'))->toBe('https://vakproef.test/login');
});
