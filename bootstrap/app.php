<?php

declare(strict_types=1);

use App\Http\Middleware\ApiThrottle;
use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\PinInstanceHost;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Infrastructure\Http\ShareAppearance;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // apiPrefix empty: the JSON API answers on /enrollments, not /api/enrollments.
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * Two that have to be in place before anything else looks at the request:
         *
         * 1. the instance's own name, forced onto every generated URL and required on the
         *    Host header, so a reset or invitation link cannot be pointed elsewhere
         *    (PW-12). First, because a redirect or a mail built by any later middleware
         *    must already be pinned;
         * 2. Laravel's own TrustProxies stays where the framework puts it (a few steps
         *    below) and reads TRUSTED_PROXIES from config/trustedproxy.php at request time
         *    - that is what makes `isSecure()` true behind nginx, and the session cookie
         *    able to carry `Secure` (PW-03).
         */
        $middleware->prepend(PinInstanceHost::class);

        // The headers (CSP, Permissions-Policy, HSTS, nosniff) on the way out (PW-07).
        // Appended, so it is inside the framework's TrustProxies and outside the route
        // group: `isSecure()` is already known, and a 419 raised by the web group's CSRF
        // check still leaves through it.
        $middleware->append(SecurityHeaders::class);

        // One correlation id and one depth counter per incoming request.
        $middleware->append(AssignCorrelationId::class);

        // The appearance every view renders with, resolved once per request so a saved
        // colour is visible on the very next page.
        $middleware->append(ShareAppearance::class);

        // An account whose access was revoked ends here, on its next request, whichever
        // door it came through. Global on purpose: the panel and the learner shell are
        // two route groups, and a revocation is not a property of either.
        $middleware->append(EnsureAccountIsActive::class);

        // The visitor's own language and light/dark choice, on the public shell only:
        // the panel keeps its own locale and its own mode (Filament stores both).
        //
        // Twice, and the order is what it fixes. Globally, because a request that matches no
        // route never enters a group: the framework renders that 404 outside every group, so
        // an English visitor got the instance's default language on `/bestaat-niet` while a
        // route that exists and refuses (`/uitnodiging/bogus`) answered English. Appended, so
        // it is inside TrustProxies and beside ShareAppearance, which shares the palette the
        // 404 also renders with.
        //
        // Then again in the `web` group, once StartSession has run: the first pass has no
        // session to read yet, and the session is the stronger of the visitor's two memories
        // ("a browser that refuses cookies still keeps their choice"). The second pass is
        // also where the panel is recognisable by its route name, so the global pass cannot
        // skip it - the panel's own ApplyAdminLocale settles that afterwards.
        $middleware->append(VisitorPreferences::class);
        $middleware->web(append: [VisitorPreferences::class]);

        // The second factor, in front of both doors: the panel appends it to its own
        // list, the learner group names it with its guard.
        $middleware->alias(['two-factor' => RequireTwoFactor::class]);

        /*
         * The JSON answer is forced as part of the `api` group itself (PW-05).
         *
         * Not from routes/api.php, which is where it used to be: the image boots with a
         * cached route table (docker/entrypoint.sh runs `route:cache`), and on a cached
         * boot Laravel reads the routes from that file and never executes the route
         * files. A group edited at load time was therefore absent from the stack that
         * actually served the request - the suite, which boots uncached, could not see
         * it, and the shipped image answered a redirect to the login page where the API
         * owed a 401. The group is rebuilt from here on every request, cached routes or
         * not, so this is the copy that survives.
         *
         * Prepended, because the priority list ranks authentication above anything it
         * does not know: listed after it, this one would run once the 401 had already
         * become a redirect. In front of the group's own entries, the caller's missing
         * Accept header still matters when authentication looks at it.
         */
        $middleware->api(prepend: [ForceJsonResponse::class]);

        /*
         * The API's budget counts before the token is looked at, and left to itself the
         * framework sorts it the other way round: its priority list ranks "authenticates"
         * above "throttle", and the api group's binding middleware drags authentication to
         * the front of every API route. A refused request would then cost nothing, which
         * is the one thing a budget exists to prevent. The throttle is not a subclass of
         * the framework's on purpose - see the class - so it is put in front of
         * authentication here, where the sorting can see it.
         */
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ApiThrottle::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // One mapping for every domain exception: a rule the caller broke is a 409, a
        // resource the instance does not have is a 404, and both answer with the code
        // the exception carries plus the sentence from lang/<locale>/errors.php. The
        // presenter returns null for anything else, so a real bug keeps its 500 and its
        // stack trace, logged with the request's correlation id.
        $exceptions->render(function (Throwable $error): ?JsonResponse {
            $presented = app(DomainErrorPresenter::class)->present($error);

            return $presented === null ? null : response()->json($presented->toArray(), $presented->status);
        });
    })->create();
