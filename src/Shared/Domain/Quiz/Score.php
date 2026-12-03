<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Quiz;

/**
 * A result as a fraction of the questions, in hundredths of a percent.
 *
 * Basis points, not a float: 69.9% must not become 70% because a division rounded the
 * wrong way. Ten questions can score 70.0 and never 69.9, and the pass mark compares two
 * integers, so the boundary is testable instead of approximate.
 */
final readonly class Score
{
    public const FULL = 10_000;

    private function __construct(private int $basisPoints) {}

    public static function of(int $correct, int $questions): self
    {
        if ($questions < 1) {
            throw new \InvalidArgumentException('A score needs at least one question.');
        }

        if ($correct < 0 || $correct > $questions) {
            throw new \InvalidArgumentException(sprintf('A score of %d out of %d is not a score.', $correct, $questions));
        }

        return new self(intdiv($correct * self::FULL, $questions));
    }

    public static function fromBasisPoints(int $basisPoints): self
    {
        if ($basisPoints < 0 || $basisPoints > self::FULL) {
            throw new \InvalidArgumentException(sprintf('%d basis points is not a score between 0 and %d.', $basisPoints, self::FULL));
        }

        return new self($basisPoints);
    }

    public function basisPoints(): int
    {
        return $this->basisPoints;
    }

    public function percent(): float
    {
        return $this->basisPoints / 100;
    }

    public function atLeast(int $percent): bool
    {
        return $this->basisPoints >= $percent * 100;
    }
}
