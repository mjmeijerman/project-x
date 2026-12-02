<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain;

use Credentia\Catalog\Domain\Exception\InvalidCourseCode;

/**
 * The short code an administrator recognises a course by, e.g. "BLS-2026".
 *
 * Normalised on the way in (upper case, trimmed): a course code is a key, and two
 * spellings of the same key are two courses nobody meant to create.
 */
final readonly class CourseCode implements \Stringable
{
    private const PATTERN = '/^[A-Z0-9][A-Z0-9-]{1,31}$/';

    private string $value;

    public function __construct(string $value)
    {
        $value = strtoupper(trim($value));

        if (preg_match(self::PATTERN, $value) !== 1) {
            throw InvalidCourseCode::withValue($value);
        }

        $this->value = $value;
    }

    public function __toString(): string
    {
        return $this->value;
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
