<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\RefusalDetails;
use Vakproef\Shared\Domain\Id;

/**
 * A lesson answered before the lessons that come before it are done.
 *
 * The curriculum is a road, not a menu: the certificate says the trainee followed it, so
 * lesson twenty is not an entry point. The refusal names the lesson that is still open,
 * because "not yet" without a name is a wall.
 */
final class LessonOutOfOrder extends \RuntimeException implements DomainRuleViolation, RefusalDetails
{
    private ?string $lesson = null;

    public static function behind(Id $enrollmentId, Id $lessonId, string $previousLesson): self
    {
        $error = new self(sprintf(
            'Lesson %s in enrollment %s comes after "%s", which is not completed.',
            $lessonId->toString(),
            $enrollmentId->toString(),
            $previousLesson,
        ));

        $error->lesson = $previousLesson;

        return $error;
    }

    public function errorCode(): string
    {
        return 'lesson_out_of_order';
    }

    /**
     * @return array<string, string>
     */
    public function details(): array
    {
        return $this->lesson === null ? [] : ['lesson' => $this->lesson];
    }
}
