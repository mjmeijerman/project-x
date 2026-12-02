<?php

declare(strict_types=1);

use App\Http\Middleware\AssignCorrelationId;
use Credentia\Catalog\Domain\Exception\CourseNotFound;
use Credentia\Enrollment\Domain\Exception\EnrollmentNotFound;
use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A rule the domain enforces, broken by a well-formed request: 409, never a 500.
        $exceptions->render(fn (DomainRuleViolation $violation) => response()->json([
            'error' => $violation->errorCode(),
            'message' => $violation->getMessage(),
        ], 409));

        $exceptions->render(fn (EnrollmentNotFound $notFound) => response()->json([
            'error' => 'enrollment_not_found',
            'message' => $notFound->getMessage(),
        ], 404));

        $exceptions->render(fn (CourseNotFound $notFound) => response()->json([
            'error' => $notFound->errorCode(),
            'message' => $notFound->getMessage(),
        ], 404));
    })->create();
