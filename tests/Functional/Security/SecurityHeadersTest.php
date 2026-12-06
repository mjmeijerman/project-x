<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * PW-03 (High) and PW-07 (Low): the headers a page carries, and the one that was missing
 * because the application could not tell it was behind TLS.
 *
 * PW-03 is not a header bug, it is a trust bug: `X-Forwarded-Proto: https` changed nothing
 * because nothing configured the proxies - so `isSecure()` was false, the session cookie
 * went out without `Secure`, and a learner who typed `http://` once sent it in clear. The
 * fix is TRUSTED_PROXIES (config('trustedproxy.proxies')), and these tests hold both halves:
 * with the proxy named the request knows it is secure and the cookie says so; with no
 * proxy named the same header is ignored, which is what keeps a laptop honest.
 */

it('sends the instance policy, the permissions policy and exactly one nosniff', function (): void {
    $response = $this->get('/login')->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'")
        ->and($policy)->toContain("object-src 'none'")
        ->and($policy)->toContain("frame-ancestors 'self'");

    // No third-party origin is reachable from a page of this instance: that is what the
    // policy is for, and it is the part a nonce-less policy still buys.
    foreach (['default-src', 'script-src', 'style-src', 'img-src', 'connect-src'] as $directive) {
        expect($policy)->toMatch('/'.preg_quote($directive, '/')." [^;]*'self'/");
    }

    // The interface hands files around as data and blob URLs and fetches them back - the
    // cropper publishes its crop that way - so `connect-src` names both. Take them out and
    // the browser journey's cropper spec fails with "Failed to fetch", which is how this
    // line got here.
    expect($policy)->toMatch('/connect-src [^;]*data:/')
        ->and($policy)->toMatch('/connect-src [^;]*blob:/');

    expect((string) $response->headers->get('Permissions-Policy'))
        ->toContain('camera=()')
        ->toContain('microphone=()')
        ->toContain('geolocation=()');

    // PW-11: one copy, not two. nginx hides the FastCGI copy and adds its own; inside the
    // application there is one, and a functional test can see that it stays one.
    expect($response->headers->all('x-content-type-options'))->toBe(['nosniff']);
});

it('sends HSTS and a Secure session cookie when the request came through the trusted proxy', function (): void {
    config(['trustedproxy.proxies' => '*', 'session.secure' => true]);

    $response = $this->get('/login', ['X-Forwarded-Proto' => 'https']);
    $response->assertOk();

    // The request now knows it was encrypted, which is the whole of PW-03 under the
    // header: a Secure cookie is only set by a request that believes it is on https.
    expect(app('request')->isSecure())->toBeTrue();

    expect((string) $response->headers->get('Strict-Transport-Security'))
        ->toContain('max-age=31536000')
        ->toContain('includeSubDomains');

    $cookies = implode("\n", $response->headers->all('set-cookie'));

    expect($cookies)->toContain('laravel-session')
        ->and(strtolower($cookies))->toContain('secure');
});

it('ignores X-Forwarded-Proto when no proxy is configured, and sends no HSTS', function (): void {
    config(['trustedproxy.proxies' => []]);

    $response = $this->get('/login', ['X-Forwarded-Proto' => 'https']);
    $response->assertOk();

    // A header anybody can write is not evidence of TLS. Without a named proxy the
    // application keeps the scheme of its own connection, so no HSTS is promised and a
    // laptop on http://localhost never tells a browser to remember one.
    expect(app('request')->isSecure())->toBeFalse()
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('carries one content security policy, with unsafe-eval in script-src, on every page', function (string $path): void {
    // The first real login on a deployment: the host's proxy added a policy of its own
    // without 'unsafe-eval', a browser enforces the intersection of the two, and every
    // Alpine component on the panel threw "unsafe-eval is not an allowed source". One
    // policy is the application's, it says 'unsafe-eval', and nothing may add a second.
    $response = $this->get($path);

    expect($response->getStatusCode())->toBeLessThan(400);

    $policies = $response->headers->all('content-security-policy');

    expect($policies)->toHaveCount(1, sprintf('%s carries %d policies; a browser enforces their intersection', $path, count($policies)));

    $policy = (string) $response->headers->get('Content-Security-Policy');

    // The panel: Filament renders Alpine expressions and Livewire writes inline bootstrap
    // scripts, so the directive cannot be dropped for a nonce-based policy that looks
    // better in a report. A test that fails here is asking for a browser journey, not for
    // a smaller assertion.
    expect($policy)->toMatch("/script-src [^;]*'unsafe-eval'/")
        ->and($policy)->toMatch("/script-src [^;]*'unsafe-inline'/");
})->with(['/', '/login', '/admin/login', '/wachtwoord-vergeten']);

it('keeps the strict policy a served file sets for itself', function (): void {
    // /brand/*: an uploaded icon is served under "nothing but its own bytes", which is
    // stricter than the instance policy. The middleware adds a policy only where there is
    // none, so the file's own survives.
    $middleware = new SecurityHeaders;

    $response = $middleware->handle(
        Request::create('/brand/vakproef1/logo-96.png'),
        static fn (): Response => new Response('', 200, [
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]),
    );

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toBe("default-src 'none'; style-src 'unsafe-inline'; sandbox");

    // The instance policy applies to everything that did not bring one.
    $plain = $middleware->handle(
        Request::create('/login'),
        static fn (): Response => new Response('', 200),
    );

    expect((string) $plain->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");
});
