<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain;

use Credentia\Shared\Domain\Id;

/**
 * One lesson completed inside one enrollment.
 */
final readonly class Progress
{
    public function __construct(
        private Id $enrollmentId,
        private Id $lessonId,
        private \DateTimeImmutable $completedAt,
    ) {}

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    public function completedAt(): \DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function isFor(Id $lessonId): bool
    {
        return $this->lessonId->equals($lessonId);
    }
}
