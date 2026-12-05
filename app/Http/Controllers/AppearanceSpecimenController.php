<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

/**
 * The specimen's own document: the shell page, and nothing of the panel around it.
 *
 * The preview used to be markup inside the settings page, which made it two lies at once.
 * Filament's reset, font stack and variables painted a shell that is not theirs, the
 * shell's own rules applied to the panel around the block, and the "phone" an admin was
 * shown was the width of their own window rather than the width a learner uses.
 *
 * A document boundary answers all three: this route renders the shell's stylesheet and the
 * shell's components into a document with no panel in it, and AdminPanelProvider's settings
 * page embeds it in an <iframe> at 375 and at 1280. The frame is the real page - the same
 * Blade components, the same `.vp` stylesheet, nothing re-implemented - and the panel's
 * CSS and the shell's CSS can no longer meet.
 *
 * What it does *not* do is save anything: the tokens are the ones the instance renders
 * with now, and the draft reaches the frame over `postMessage` (see the frames view). A
 * preview may not be a second write path (ADR-0003, ADR-0007).
 */
final readonly class AppearanceSpecimenController
{
    public function __invoke(Request $request): View
    {
        // The settings page itself is guarded by the same feature, by the same switch.
        abort_unless(app(EnabledFeatures::class)->isEnabled(Feature::Appearance), 404);

        $tokens = app(CurrentAppearance::class)->tokens();
        $mode = $request->string('mode')->toString() === 'dark' ? 'dark' : 'light';

        return view('filament.appearance-specimen-frame', [
            'tokens' => $tokens,
            'mode' => $mode,
            'label' => __('panel.mode.'.$mode),
            'logoUrl' => app(PublicLogo::class)->url($tokens->logo),
        ]);
    }
}
