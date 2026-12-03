<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Can this markdown survive a round trip through the visual editor?
 *
 * The two modes edit one document and markdown is what is stored, so a construct the
 * visual editor cannot render *and* write back must never be handed to it: opening the
 * body in Visueel would load a version of it that is already missing the construct, and
 * saving would make that loss permanent. The panel asks this first, and when the answer
 * is "no" it does the only honest thing - it stays in Markdown mode and says why.
 *
 * The constructs, and why each one is out:
 *   - raw HTML: `<div>`, `<br>`, `<sup>` are stripped before the editor ever sees them,
 *     and an editor that never saw them cannot write them back;
 *   - a footnote (`[^1]`): no tool in the toolbar makes one, and the renderer would turn
 *     the reference into literal text;
 *   - a merged table cell: GFM pipe tables have no colspan or rowspan, and flattening one
 *     silently changes what the table says.
 */
final class MarkdownRoundTrip
{
    private function __construct() {}

    public static function refuses(?string $markdown): bool
    {
        $text = (string) $markdown;

        if (trim($text) === '') {
            return false;
        }

        if (preg_match('/<\/?[a-z][a-z0-9]*(\s[^>]*)?>/i', $text) === 1) {
            return true;
        }

        if (preg_match('/\[\^[^\]]+\]/', $text) === 1) {
            return true;
        }

        return preg_match('/\b(colspan|rowspan)\s*=/i', $text) === 1;
    }

    /**
     * The sentence the panel shows instead of opening Visueel.
     */
    public static function sentence(): string
    {
        return __('catalog.visual_refused');
    }
}
