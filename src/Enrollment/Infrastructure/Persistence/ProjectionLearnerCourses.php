<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Vakproef\Enrollment\Application\Query\LearnerCourse;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Application\Query\LearnerCourseSummary;
use Vakproef\Enrollment\Application\Query\LearnerLesson;
use Vakproef\Enrollment\Domain\EnrollmentStatus;
use Vakproef\Enrollment\Domain\LessonSequence;
use Vakproef\Shared\Domain\Id;

/**
 * The learner's own view of their courses, read from two tables in one schema.
 *
 * Both tables are Enrollment's: the enrollment it owns and the curriculum it projected
 * from Catalog's facts. The join is inside the context, which is the only place a join
 * is allowed - nothing here reaches into Catalog or Certification.
 */
final readonly class ProjectionLearnerCourses implements LearnerCourses
{
    public function __construct(private DatabaseManager $databases) {}

    public function forLearner(Id $learnerId): array
    {
        $courses = [];

        $rows = $this->connection()
            ->table('enrollments as e')
            ->leftJoin('course_curriculum as c', 'c.course_id', '=', 'e.course_id')
            ->where('e.learner_id', $learnerId->toString())
            ->whereIn('e.status', self::accessible())
            ->orderBy('e.enrolled_at')
            ->get(['e.course_id', 'e.status', 'e.curriculum', 'c.title', 'c.lessons']);

        $completed = $this->completedByCourse($learnerId);

        foreach ($rows as $row) {
            $courseId = (string) $row->course_id;

            /** @var list<string> $curriculum */
            $curriculum = self::decode($row->curriculum);

            $courses[] = new LearnerCourseSummary(
                $courseId,
                self::text($row->title),
                (string) $row->status,
                count($curriculum),
                count(array_intersect($curriculum, $completed[$courseId] ?? [])),
            );
        }

        return $courses;
    }

    public function course(Id $learnerId, Id $courseId): ?LearnerCourse
    {
        $row = $this->connection()
            ->table('enrollments as e')
            ->leftJoin('course_curriculum as c', 'c.course_id', '=', 'e.course_id')
            ->where('e.learner_id', $learnerId->toString())
            ->where('e.course_id', $courseId->toString())
            ->whereIn('e.status', self::accessible())
            ->first(['e.status', 'e.curriculum', 'c.title', 'c.lessons']);

        if ($row === null) {
            return null;
        }

        /** @var list<string> $curriculum */
        $curriculum = self::decode($row->curriculum);

        $completed = array_values(array_intersect(
            $curriculum,
            $this->completedLessons($learnerId, $courseId),
        ));

        /** @var list<array{lesson_id?: string, title?: string, position?: int}> $projected */
        $projected = self::decode($row->lessons);

        $titles = [];

        foreach ($curriculum as $position => $lessonId) {
            $titles[$lessonId] = self::lessonTitle($projected, $lessonId, $position);
        }

        $lessons = [];

        // The order rule is the domain's, asked once for the whole course: the page renders
        // what the aggregate would refuse, instead of working it out a second time.
        foreach (LessonSequence::access($curriculum, $completed, $titles) as $position => $access) {
            $lessons[] = new LearnerLesson(
                $access->lessonId,
                $titles[$access->lessonId],
                $position + 1,
                $access->completed,
                $access->open,
                $access->waitingFor,
                $access->waitingForPosition,
                $access->waitingForLessonId,
            );
        }

        return new LearnerCourse(
            $courseId->toString(),
            self::text($row->title),
            (string) $row->status,
            $lessons,
            count($completed),
        );
    }

    public function enrollment(Id $learnerId, Id $courseId): ?Id
    {
        $row = $this->connection()
            ->table('enrollments')
            ->where('learner_id', $learnerId->toString())
            ->where('course_id', $courseId->toString())
            ->whereIn('status', self::accessible())
            ->first(['id']);

        return $row === null ? null : Id::fromString((string) $row->id);
    }

    /**
     * What counts as access. A cancelled enrollment is gone: the page answers 404 on
     * the very next request, which is what revoking access has to mean.
     *
     * @return list<string>
     */
    private static function accessible(): array
    {
        return [EnrollmentStatus::Active->value, EnrollmentStatus::Completed->value];
    }

    /**
     * @return array<string, list<string>>
     */
    private function completedByCourse(Id $learnerId): array
    {
        $completed = [];

        $rows = $this->connection()
            ->table('enrollment_progress as p')
            ->join('enrollments as e', 'e.id', '=', 'p.enrollment_id')
            ->where('e.learner_id', $learnerId->toString())
            ->whereIn('e.status', self::accessible())
            ->get(['e.course_id', 'p.lesson_id']);

        foreach ($rows as $row) {
            $completed[(string) $row->course_id][] = (string) $row->lesson_id;
        }

        return $completed;
    }

    /**
     * @return list<string>
     */
    private function completedLessons(Id $learnerId, Id $courseId): array
    {
        $rows = $this->connection()
            ->table('enrollment_progress as p')
            ->join('enrollments as e', 'e.id', '=', 'p.enrollment_id')
            ->where('e.learner_id', $learnerId->toString())
            ->where('e.course_id', $courseId->toString())
            ->whereIn('e.status', self::accessible())
            ->get(['p.lesson_id']);

        $lessons = [];

        foreach ($rows as $row) {
            $lessons[] = (string) $row->lesson_id;
        }

        return $lessons;
    }

    /**
     * @param  list<array{lesson_id?: string, title?: string, position?: int}>  $projected
     */
    private static function lessonTitle(array $projected, string $lessonId, int $position): string
    {
        foreach ($projected as $lesson) {
            if (($lesson['lesson_id'] ?? null) === $lessonId && isset($lesson['title']) && $lesson['title'] !== '') {
                return (string) $lesson['title'];
            }
        }

        // A lesson whose title never reached the projection still has a place in the
        // list: a course that renders five of its six lessons is worse than one that
        // renders all six with a neutral label.
        return __('enrollment.lesson_fallback', ['position' => $position + 1]);
    }

    private static function text(mixed $title): string
    {
        return is_string($title) && $title !== '' ? $title : __('enrollment.course_fallback');
    }

    /**
     * @return array<int, mixed>
     */
    private static function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function connection(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->databases->connection('enrollment');

        return $connection;
    }
}
