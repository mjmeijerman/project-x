<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Infrastructure\Theme\PublicIcon;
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
        private PublicIcon $icon,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tokens = $this->appearance->tokens();

        View::share('theme', $tokens);
        View::share('logoUrl', $this->logo->url($tokens->logo));

        // The tab icon, the bookmark tile and the touch icon: one list, in one of three
        // states (an uploaded favicon, the logo's contained square, or the shipped icon),
        // so every page in the instance shows the same one. The view renders the list; it
        // does not decide it.
        View::share('faviconLinks', $this->icon->links($tokens->icon, $tokens->logo));

        return $next($request);
    }
}
