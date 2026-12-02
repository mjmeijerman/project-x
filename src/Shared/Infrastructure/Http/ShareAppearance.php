<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Http;

use Closure;
use Credentia\Shared\Application\Appearance\CurrentAppearance;
use Credentia\Shared\Infrastructure\Theme\PublicLogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands every view the appearance this instance has *now*.
 *
 * Per request, not once at boot: an admin who saves a colour must see it on the next
 * page, and a process that keeps the first token set it ever read would serve the old
 * skin until it restarted. One resolution per request, one query at most (a deployment
 * with no saved row reads nothing at all).
 */
final readonly class ShareAppearance
{
    public function __construct(
        private CurrentAppearance $appearance,
        private PublicLogo $logo,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tokens = $this->appearance->tokens();

        View::share('theme', $tokens);
        View::share('logoUrl', $this->logo->url($tokens->logo));

        return $next($request);
    }
}
