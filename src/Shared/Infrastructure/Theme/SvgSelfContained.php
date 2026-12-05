<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * The static check an uploaded SVG passes before it is stored as this instance's icon.
 *
 * The brand route serves the file from the instance's own origin, so "an SVG is a
 * document" is the whole risk, in two shapes:
 *
 *   - code that runs here: a `<script>`, an `on…` handler, a `<foreignObject>` (which
 *     carries HTML), an entity declaration, a `javascript:` URL;
 *   - code or bytes that run *somewhere else*: an `<image href="https://…">` makes every
 *     visitor's browser fetch the uploader's URL, which turns our own icon URL into a
 *     tracking pixel that leaks the IP and the browser of every person who opens a page
 *     (PW-15).
 *
 * Both are refused rather than rewritten. An icon is one small file the admin can fix in
 * their editor in a minute; a sanitiser that quietly deletes half a mark is a mystery, and
 * a sanitiser is only as good as its last missed construct. `data:` URLs stay: those bytes
 * travel inside the file, so nothing is fetched.
 *
 * What decides is the document, not the label: the extension is a hint from the browser.
 * The text is entity-decoded before it is inspected, because an `h` written as a numeric
 * entity is the same URL to a parser and would slip past a check that read the raw bytes.
 */
final class SvgSelfContained
{
    /** Long enough to recognise a reference in a log line, short enough not to paste a file. */
    private const DETAIL_LIMIT = 120;

    /**
     * The reason this document may not be served, or null when it may.
     */
    public static function inspect(string $contents): ?SvgRefusal
    {
        $text = html_entity_decode($contents, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/<svg\b/i', $text) !== 1) {
            return new SvgRefusal(SvgProblem::Root);
        }

        if (preg_match('/<script\b|<foreignObject\b|<!ENTITY|\son[a-z]+\s*=|javascript:/i', $text) === 1) {
            return new SvgRefusal(SvgProblem::Script);
        }

        return self::externalReference($text);
    }

    /**
     * The first reference that leaves this instance, in document order, or null.
     *
     * Four ways an SVG can reach out, and each is checked by what it *resolves to* rather
     * than by which attribute carried it: a `href`, a `src`, a `url(...)` in a style or a
     * `<style>` block, an `@import`, and the `xml-stylesheet` processing instruction.
     */
    private static function externalReference(string $text): ?SvgRefusal
    {
        if (preg_match('/<\?xml-stylesheet\b/i', $text) === 1) {
            return new SvgRefusal(SvgProblem::External, '<?xml-stylesheet');
        }

        if (preg_match('/@import\b/i', $text) === 1) {
            return new SvgRefusal(SvgProblem::External, '@import');
        }

        $patterns = [
            // url(https://…), url("…"), url(#gradient)
            '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\s]*))\s*\)/i',
            // href="…", xlink:href='…', src=…, data="…"
            '/(?<![\w:-])(?:xlink:href|href|src|data)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) === false) {
                continue;
            }

            foreach ($matches as $match) {
                // An unmatched trailing group is not in the array at all, not an empty
                // string, so the three alternatives are read tolerantly.
                $target = trim(($match[1] ?? '').($match[2] ?? '').($match[3] ?? ''));

                if (self::isLocal($target)) {
                    continue;
                }

                return new SvgRefusal(SvgProblem::External, self::detail($target));
            }
        }

        return null;
    }

    /**
     * A fragment (`#shape`) or inline bytes (`data:`): both are answered from the file
     * itself, so neither costs a request. Everything else - a host, a scheme, a path -
     * is a fetch from somewhere this instance does not control.
     */
    private static function isLocal(string $target): bool
    {
        if ($target === '') {
            return true;
        }

        if (str_starts_with($target, '#')) {
            return true;
        }

        // Whitespace and control characters are how a scheme is hidden from a reader while
        // the parser still sees "https": inspect the value as the parser would.
        $normalised = strtolower((string) preg_replace('/[\x00-\x20]+/', '', $target));

        return str_starts_with($normalised, 'data:');
    }

    private static function detail(string $target): string
    {
        return strlen($target) > self::DETAIL_LIMIT
            ? substr($target, 0, self::DETAIL_LIMIT).'…'
            : $target;
    }
}
