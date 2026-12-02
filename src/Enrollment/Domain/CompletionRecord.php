<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain;

use Credentia\Shared\Domain\Id;

/**
 * The moment an enrollment became complete, kept on the aggregate so "when was
 * this learner done" is one read and not a scan of every progress row.
 */
final readonly class CompletionRecord
{
    public function __construct(
        private Id $enrollmentId,
        private \DateTimeImmutable $completedAt,
        private int $lessonCount,
    ) {}

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function completedAt(): \DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function lessonCount(): int
    {
        return $this->lessonCount;
    }
}
