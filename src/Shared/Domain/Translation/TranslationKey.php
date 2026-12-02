<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Translation;

use Credentia\Shared\Domain\Exception\InvalidTranslationKey;

/**
 * A shipped translation key, in the dot notation the lang files already use
 * ("enrollment.completed.title").
 *
 * The admin overrides the value of a key like this one; it can never invent one,
 * because a key that is not in the files has nothing to fall back to.
 */
final readonly class TranslationKey implements \Stringable
{
    private const PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)+$/';

    private function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): self
    {
        if (preg_match(self::PATTERN, $value) !== 1) {
            throw InvalidTranslationKey::malformed($value);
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
