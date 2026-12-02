<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Theme;

/**
 * An upload that is not a logo this instance may serve.
 *
 * Not a domain exception: a file that is too large, of the wrong type or not an image
 * at all is input, and every rule it breaks is checked before anything is stored.
 */
final class InvalidLogo extends \RuntimeException
{
    public static function tooLarge(int $bytes): self
    {
        return new self(sprintf('logo: %d bytes is larger than the 4 MB an upload may be.', $bytes));
    }

    public static function unsupportedType(): self
    {
        return new self('logo: only PNG, JPEG and WebP images are accepted (no SVG: it can carry script).');
    }

    public static function unreadable(): self
    {
        return new self('logo: the file could not be decoded as an image.');
    }
}
