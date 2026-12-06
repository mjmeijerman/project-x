<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The three headers the application itself can promise, on every response it renders.
 *
 * PW-07: no `Content-Security-Policy` and no `Permissions-Policy` anywhere. Neither closed
 * a hole on its own in this review; both cost one line and remove a class of them: a CSP
 * that names its origins is what turns an injected `<script src="//elsewhere">` from an
 * incident into a console message, and a Permissions-Policy keeps a page (and anything
 * injected into it) away from the camera and the microphone of a nurse's phone.
 *
 * The policy is deliberately the permissive end of "self only": the panel renders Alpine
 * expressions and Livewire writes inline bootstrap scripts, so `'unsafe-inline'` and
 * `'unsafe-eval'` stay in `script-src`. What it does buy - and what a test can hold it to -
 * is that no origin but this instance may be loaded from: a compromised dependency, an
 * injected tag or a markdown link cannot pull code from a third party. Tightening it to a
 * nonce-based policy is a change of its own, with the browser journey as the proof.
 *
 * 'unsafe-eval' in `script-src` is a decision, not an oversight, and it is the directive that
 * cost a first login: a browser enforces the intersection of every Content-Security-Policy on
 * a response, and a proxy in front that added a policy of its own - without 'unsafe-eval' -
 * left every Alpine component on the panel throwing "unsafe-eval is not an allowed source".
 * So exactly one policy may reach a browser, and this one is it: the edge adds a policy only
 * to the files it answers from disk (deploy/nginx.conf) and none to a FastCGI response.
 * tests/Functional/Security/SecurityHeadersTest.php pins both - one header, and the directive.
 *
 * `connect-src` carries `data:` and `blob:` because the interface hands files around as
 * object URLs: the cropper publishes its crop as a data URL for the field that owns the
 * upload, and the browser journey reads it back by fetching that URL. Refusing them broke a
 * journey without closing anything - a page that may already POST to itself gains nothing
 * from reading its own bytes.
 *
 * PW-03's other half: HSTS. It is only sent on a request the application believes is
 * secure, which once TRUSTED_PROXIES names the proxy means "nginx said https" - a plain-HTTP
 * request must not carry it, or a laptop on http://localhost would tell its browser to
 * remember a promise for a year. deploy/nginx.conf sends it at the edge as well, for the
 * files that never reach PHP (favicon, robots.txt) and for the responses that die before a
 * middleware runs (419, 400); the FastCGI copy is hidden there, so exactly one arrives.
 *
 * X-Content-Type-Options is the same value nginx already sends. It is set here too because
 * the application answers on its own in the test stack, in the smoke test and behind any
 * proxy that is not ours; nginx hides the FastCGI copy and adds its own for the static
 * files, so the doubled header PW-11 found on /brand/* is exactly one everywhere.
 */
final class SecurityHeaders
{
    private const POLICY = "default-src 'self'; "
        ."base-uri 'self'; "
        ."object-src 'none'; "
        ."frame-ancestors 'self'; "
        ."form-action 'self'; "
        ."script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
        ."style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: blob:; "
        ."font-src 'self' data:; "
        ."media-src 'self'; "
        ."connect-src 'self' data: blob:; "
        ."worker-src 'self' blob:; "
        ."manifest-src 'self'";

    /**
     * Everything the product never asks for, refused by name: a browser that honours this
     * list cannot be talked into a camera prompt by a page that was not written here.
     */
    private const PERMISSIONS = 'accelerometer=(), camera=(), display-capture=(), '
        .'geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', self::PERMISSIONS);

        // A file the product serves under a policy of its own (an uploaded icon: nothing
        // but its own bytes) keeps it; an HTML page gets the instance policy.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::POLICY);
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
