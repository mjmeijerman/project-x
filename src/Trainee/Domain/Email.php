<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain;

use Vakproef\Trainee\Domain\Exception\InvalidEmail;

/**
 * The address a trainee is invited at and signs in with.
 *
 * Stored lower-cased and trimmed, so "Anna@Example.com " and "anna@example.com" are
 * one account and not two. This value object is the only place that decides what an
 * address is; the form request only asks.
 */
final readonly class Email implements \Stringable
{
    private function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): self
    {
        $normalised = mb_strtolower(trim($value));

        if (filter_var($normalised, \FILTER_VALIDATE_EMAIL) === false || mb_strlen($normalised) > 254) {
            throw InvalidEmail::becauseItIsNotAnAddress($value);
        }

        return new self($normalised);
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
