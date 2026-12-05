<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * An upload that is not a logo this instance may serve.
 *
 * Not a domain exception: a file that is too large, of the wrong type or not an image
 * at all is input, and every rule it breaks is checked before anything is stored.
 *
 * Two sentences per refusal, on purpose. `getMessage()` is the log line an operator
 * reads when something odd happened, in English like every other log line. `sentence()`
 * is what the admin sees in the panel, and it is a translation key: the appearance page
 * is a Dutch page for a Dutch admin, and a panel that answers in English is the defect
 * (PR 17) this keeps from coming back through an error path.
 */
final class InvalidLogo extends \RuntimeException
{
    private function __construct(private readonly string $key, string $technical)
    {
        parent::__construct($technical);
    }

    public static function tooLarge(int $bytes): self
    {
        return new self('panel.brand.logo_too_large', sprintf('logo: %d bytes is larger than the 12 MB an upload may be.', $bytes));
    }

    public static function unsupportedType(): self
    {
        return new self('panel.brand.logo_type', 'logo: only PNG, JPEG and WebP images are accepted (no SVG: it can carry script).');
    }

    /**
     * An SVG that reached the server, even though the field refuses it before upload.
     *
     * Its own sentence, because "use PNG" and "we do not take SVG for a logo" are two
     * different answers and an admin who exported the wrong file deserves the second.
     */
    public static function svg(): self
    {
        return new self('panel.brand.svg_logo_refused', 'logo: an SVG logo is refused; a wordmark in a mail header is a security surface we do not need.');
    }

    public static function unreadable(): self
    {
        return new self('panel.brand.logo_unreadable', 'logo: the file could not be decoded as an image.');
    }

    /**
     * The sentence the admin reads, in their own language.
     */
    public function sentence(): string
    {
        return (string) __(''.$this->key);
    }
}
