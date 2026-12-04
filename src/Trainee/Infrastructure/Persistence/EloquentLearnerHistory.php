<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Application\LearnerHistory;

/**
 * Answers the two questions from the projections the other contexts already publish.
 *
 * Read-only, one table per query, no join across schemas (ADR-0004): the enrollment
 * connection holds the seats and the course titles Enrollment projected from Catalog,
 * and the certification connection holds the certificates. Nothing here writes, and
 * nothing here imports another context's code.
 */
final readonly class EloquentLearnerHistory implements LearnerHistory
{
    public function __construct(private DatabaseManager $database) {}

    public function activeCourseName(Id $learnerId): ?string
    {
        $enrollment = $this->database->connection('enrollment')
            ->table('enrollments')
            ->where('learner_id', $learnerId->toString())
            ->where('status', 'active')
            ->first(['course_id']);

        if ($enrollment === null) {
            return null;
        }

        $courseId = (string) $enrollment->course_id;

        // The projected content first: that is the title the learner's own pages print.
        // A projection that has not arrived yet still has the curriculum's own title, and
        // the id is a last resort - the refusal must name the course even when this
        // instance has not translated it yet, because the admin has to go and cancel it.
        $content = $this->database->connection('enrollment')
            ->table('enrollment_course_content')
            ->where('course_id', $courseId)
            ->first(['title']);

        $titles = $content === null ? [] : json_decode((string) $content->title, true);

        if (is_array($titles)) {
            $title = $titles[app()->getLocale()] ?? reset($titles);

            if (is_string($title) && $title !== '') {
                return $title;
            }
        }

        $curriculum = $this->database->connection('enrollment')
            ->table('course_curriculum')
            ->where('course_id', $courseId)
            ->value('title');

        return is_string($curriculum) && $curriculum !== '' ? $curriculum : $courseId;
    }

    public function hasRecords(Id $learnerId): bool
    {
        $seats = $this->database->connection('enrollment')
            ->table('enrollments')
            ->where('learner_id', $learnerId->toString())
            ->exists();

        if ($seats) {
            return true;
        }

        return $this->database->connection('certification')
            ->table('certificates')
            ->where('learner_id', $learnerId->toString())
            ->exists();
    }
}
