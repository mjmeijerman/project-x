<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Translation;

use Credentia\Shared\Domain\Exception\UnsupportedLocale;

/**
 * One of the two locales an instance ships. Not an arbitrary string: the lang
 * files are the contract, and a locale without files has no keys to override.
 */
final readonly class Locale implements \Stringable
{
    public const SHIPPED = ['nl', 'en'];

    private function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): self
    {
        if (! in_array($value, self::SHIPPED, true)) {
            throw UnsupportedLocale::named($value, self::SHIPPED);
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
