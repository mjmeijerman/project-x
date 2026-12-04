<?php

declare(strict_types=1);

use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RequireTwoFactor;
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
        $middleware->web(append: [VisitorPreferences::class]);

        // The second factor, in front of both doors: the panel appends it to its own
        // list, the learner group names it with its guard.
        $middleware->alias(['two-factor' => RequireTwoFactor::class]);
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
