<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on QuizAttemptRequested, and by nothing else.
 */
final readonly class RecordQuizAttempt implements Command
{
    /**
     * @param  array<string, string>  $answers  question id => option id
     */
    public function __construct(
        public Id $enrollmentId,
        public string $ownerType,
        public Id $ownerId,
        public array $answers,
    ) {}

    public function commandName(): string
    {
        return 'enrollment.record_quiz_attempt';
    }
}
