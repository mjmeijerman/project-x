<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * What was found in an SVG that stops it being served, and the reference that did it.
 *
 * `detail` is the offending value (a href, a `url(...)`, an `@import`), untranslated: it
 * belongs in the log line, not in the sentence an admin reads.
 */
final readonly class SvgRefusal
{
    public function __construct(
        public SvgProblem $problem,
        public ?string $detail = null,
    ) {}
}
