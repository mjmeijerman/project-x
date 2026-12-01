<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain;

/**
 * A universally unique identifier, used as the identity of every aggregate root
 * and entity that crosses a bounded-context boundary.
 *
 * Value object: immutable, compared by value, never generated inside the
 * domain model itself (the caller supplies it, so tests stay deterministic).
 */
final readonly class Id implements \Stringable
{
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    private function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): self
    {
        if (preg_match(self::PATTERN, $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a valid UUID version 4.', $value));
        }

        return new self(strtolower($value));
    }

    /**
     * Generates a version 4 UUID from cryptographically secure randomness.
     */
    public static function generate(): self
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return new self(vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }
}
