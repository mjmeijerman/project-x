<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * Why an SVG may not be served as this instance's own icon.
 *
 * Named, not numbered: the refusal an admin reads is one sentence (they cannot act on
 * "reason 2"), while the log line and the tests name the check that fired, so a reader of
 * a log knows whether to look for a script or for a link to somewhere else.
 */
enum SvgProblem: string
{
    /** A `<script>`, an `on…` handler, a `<foreignObject>` or an entity declaration. */
    case Script = 'script';

    /** A reference that leaves this instance: a remote `href`, `url(...)`, `@import`. */
    case External = 'external_reference';

    /** Not an SVG document at all: no `<svg>` root, so no rule below applies to it. */
    case Root = 'not_an_svg';

    /**
     * The half of the sentence the log line names: what was found, in a few words.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::Script => 'carries script, an event handler or an entity declaration',
            self::External => 'references another origin',
            self::Root => 'has no <svg> root element',
        };
    }
}
