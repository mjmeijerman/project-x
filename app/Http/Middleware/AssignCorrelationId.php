<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Application\CorrelationContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts the one correlation id of an incoming request and resets the depth counter.
 *
 * A request may carry its own id (X-Correlation-Id), a proxy may have started it;
 * the response carries the id back so a caller can quote it in a bug report.
 */
final readonly class AssignCorrelationId
{
    public function __construct(
        private CorrelationContext $correlation,
        private ChainGuard $guard,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->guard->reset();

        $correlationId = $this->correlation->start($request->header('X-Correlation-Id'));

        $response = $next($request);
        $response->headers->set('X-Correlation-Id', $correlationId->toString());

        return $response;
    }
}
