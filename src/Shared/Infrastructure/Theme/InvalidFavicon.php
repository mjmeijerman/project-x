<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * An upload that is not a favicon this instance may serve.
 *
 * Its own exception rather than a flag on InvalidLogo, because the two uploads have
 * different rules: a favicon may be an SVG, a logo may not. Sharing one message would
 * tell an admin the wrong rule for the field they used.
 *
 * Both ceilings are *input* ceilings ("pick a smaller file" only ever answers "this is
 * bigger than 12 MB"), never a stored size: what this instance serves is a rendition
 * this class wrote.
 *
 * Like InvalidLogo: `getMessage()` is the English log line, `sentence()` is the
 * translated sentence the panel shows.
 */
final class InvalidFavicon extends \RuntimeException
{
    private function __construct(
        private readonly string $key,
        string $technical,
        private readonly ?SvgProblem $svgProblem = null,
        private readonly ?string $detail = null,
    ) {
        parent::__construct($technical);
    }

    public static function tooLarge(int $bytes): self
    {
        return new self('panel.brand.favicon_too_large', sprintf('favicon: %d bytes is larger than the 12 MB an upload may be.', $bytes));
    }

    /**
     * An SVG above its own, much smaller ceiling.
     *
     * Its own sentence, because "shrink the photo" and "this is not a photograph" are two
     * different answers and the second one has room to say what to bring instead.
     */
    public static function svgTooLarge(int $bytes): self
    {
        return new self('panel.brand.favicon_svg_too_large', sprintf('favicon: the SVG is %d bytes, larger than the 1 MB an SVG may be.', $bytes));
    }

    public static function unsupportedType(): self
    {
        return new self('panel.brand.favicon_type', 'favicon: only PNG, JPEG, WebP and SVG are accepted.');
    }

    public static function unreadable(): self
    {
        return new self('panel.brand.favicon_unreadable', 'favicon: the file could not be decoded as an image or an SVG.');
    }

    /**
     * An SVG with script, an event handler or a reference to another origin in it.
     *
     * Not a type problem: the file is an SVG, and it is refused because the brand route
     * serves it from this instance's own origin, where a document that runs code is an
     * XSS hole, and a document that fetches something turns every visitor into a hit on
     * somebody else's server (PW-15). The reason is named in the log line and in
     * `reason()`, and the value that carried it in `detail()` - the admin reads one
     * sentence, because either half of it is one thing to fix in their own editor.
     */
    public static function unsafeSvg(SvgProblem $problem = SvgProblem::Script, ?string $detail = null): self
    {
        return new self(
            'panel.brand.favicon_svg_unsafe',
            sprintf('favicon: the SVG %s%s.', $problem->explanation(), $detail === null ? '' : sprintf(' (%s)', $detail)),
            $problem,
            $detail,
        );
    }

    /**
     * Which check refused the file: `script`, `external_reference` or `not_an_svg`.
     */
    public function reason(): ?string
    {
        return $this->svgProblem?->value;
    }

    /**
     * The reference that was refused, for a log line or a test.
     */
    public function detail(): ?string
    {
        return $this->detail;
    }

    /**
     * The sentence the admin reads, in their own language.
     */
    public function sentence(): string
    {
        return (string) __(''.$this->key);
    }
}
