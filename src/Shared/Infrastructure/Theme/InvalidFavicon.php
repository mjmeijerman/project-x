<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * An upload that is not a favicon this instance may serve.
 *
 * Its own exception rather than a flag on InvalidLogo, because the two uploads have
 * different rules: a favicon is 512 kB at most and may be an SVG, a logo is 4 MB and may
 * not. Sharing one message would tell an admin the wrong limit for the field they used.
 *
 * Like InvalidLogo: `getMessage()` is the English log line, `sentence()` is the
 * translated sentence the panel shows.
 */
final class InvalidFavicon extends \RuntimeException
{
    private function __construct(private readonly string $key, string $technical)
    {
        parent::__construct($technical);
    }

    public static function tooLarge(int $bytes): self
    {
        return new self('panel.brand.favicon_too_large', sprintf('favicon: %d bytes is larger than the 512 kB an icon may be.', $bytes));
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
     * XSS hole.
     */
    public static function unsafeSvg(): self
    {
        return new self('panel.brand.favicon_svg_unsafe', 'favicon: the SVG carries a script, an event handler or an external reference.');
    }

    /**
     * The sentence the admin reads, in their own language.
     */
    public function sentence(): string
    {
        return (string) __(''.$this->key);
    }
}
