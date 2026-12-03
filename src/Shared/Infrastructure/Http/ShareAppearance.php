<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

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

        // The tab icon is its own rendition: a 128px logo scaled down by the browser is
        // a blurry favicon, and an uploaded logo that never reaches the tab is the
        // defect this shares the right files for.
        View::share('logoIcons', [
            32 => $this->logo->rendition($tokens->logo, 32),
            96 => $this->logo->rendition($tokens->logo, 96),
            180 => $this->logo->rendition($tokens->logo, 180),
        ]);

        return $next($request);
    }
}
