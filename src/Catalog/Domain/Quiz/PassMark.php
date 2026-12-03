<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Quiz;

use Vakproef\Catalog\Domain\Exception\InvalidPassMark;
use Vakproef\Shared\Domain\Quiz\Score;

/**
 * The percentage a trainee must score on a final exam, as course data.
 *
 * Never a constant in PHP: a course may ask 70, another 80, and the number lives on the
 * course's exam set with the rest of its content.
 */
final readonly class PassMark
{
    private function __construct(private int $percent) {}

    public static function ofPercent(int $percent): self
    {
        if ($percent < 1 || $percent > 100) {
            throw InvalidPassMark::because($percent);
        }

        return new self($percent);
    }

    public function percent(): int
    {
        return $this->percent;
    }

    public function accepts(Score $score): bool
    {
        return $score->atLeast($this->percent);
    }
}
