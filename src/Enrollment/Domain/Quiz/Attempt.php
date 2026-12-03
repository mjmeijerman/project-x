<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Quiz;

use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Quiz\Score;

/**
 * One submission of one question set, with the answers that produced its score.
 *
 * The answers are kept, not only the number: "why did this trainee fail" is answerable
 * from the attempt, and a retry that is scored from a stored attempt is a different thing
 * from a retry that re-reads the form.
 */
final readonly class Attempt
{
    public const LESSON = 'lesson';

    public const EXAM = 'course';

    /**
     * @param  array<string, string>  $answers  question id => option id
     */
    public function __construct(
        private Id $id,
        private string $ownerType,
        private Id $ownerId,
        private array $answers,
        private Score $score,
        private bool $passed,
        private \DateTimeImmutable $recordedAt,
    ) {}

    public function id(): Id
    {
        return $this->id;
    }

    public function ownerType(): string
    {
        return $this->ownerType;
    }

    public function ownerId(): Id
    {
        return $this->ownerId;
    }

    /**
     * @return array<string, string>
     */
    public function answers(): array
    {
        return $this->answers;
    }

    public function score(): Score
    {
        return $this->score;
    }

    public function passed(): bool
    {
        return $this->passed;
    }

    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function isExam(): bool
    {
        return $this->ownerType === self::EXAM;
    }

    public function isFor(string $ownerType, Id $ownerId): bool
    {
        return $this->ownerType === $ownerType && $this->ownerId->equals($ownerId);
    }
}
