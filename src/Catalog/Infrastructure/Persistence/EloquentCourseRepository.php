<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Vakproef\Catalog\Domain\Course;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Curriculum;
use Vakproef\Shared\Domain\Id;

final readonly class EloquentCourseRepository implements CourseRepository
{
    public function __construct(private CourseMapper $mapper) {}

    public function get(Id $courseId): ?Course
    {
        $record = CourseRecord::query()->find($courseId->toString());

        if (! $record instanceof CourseRecord) {
            return null;
        }

        return $this->mapper->toDomain($record, $this->lessonsFor($courseId), $this->prerequisitesFor($courseId));
    }

    /**
     * Writes the whole aggregate: the course row, then its curriculum, replaced as a
     * unit so the tables can never disagree with the aggregate.
     *
     * A lesson the curriculum still has is updated in place, never deleted and rewritten:
     * its minutes and anything else that hangs off the row belong to the lesson, and a
     * publish that silently dropped them would make a duration vanish the moment an admin
     * touched the course.
     */
    public function save(Course $course): void
    {
        CourseRecord::query()->updateOrCreate(
            ['id' => $course->id()->toString()],
            $this->mapper->toAttributes($course),
        );

        $courseId = $course->id()->toString();

        $curriculum = $course->curriculum();

        CourseLessonRecord::query()
            ->where('course_id', $courseId)
            ->whereNotIn('id', array_map(static fn ($lesson): string => $lesson->id()->toString(), $curriculum->lessons()))
            ->delete();

        CoursePrerequisiteRecord::query()->where('course_id', $courseId)->delete();

        foreach ($curriculum->lessons() as $lesson) {
            CourseLessonRecord::query()->updateOrCreate(['id' => $lesson->id()->toString()], [
                'id' => $lesson->id()->toString(),
                'course_id' => $courseId,
                'title' => $lesson->title(),
                'position' => $lesson->position(),
            ]);
        }

        foreach ($this->edges($curriculum) as [$lessonId, $requiredLessonId]) {
            CoursePrerequisiteRecord::query()->create([
                'course_id' => $courseId,
                'lesson_id' => $lessonId,
                'required_lesson_id' => $requiredLessonId,
            ]);
        }
    }

    /**
     * @return list<CourseLessonRecord>
     */
    private function lessonsFor(Id $courseId): array
    {
        $lessons = [];

        /** @var CourseLessonRecord $row */
        foreach (CourseLessonRecord::query()->where('course_id', $courseId->toString())->orderBy('position')->get() as $row) {
            $lessons[] = $row;
        }

        return $lessons;
    }

    /**
     * @return list<CoursePrerequisiteRecord>
     */
    private function prerequisitesFor(Id $courseId): array
    {
        $prerequisites = [];

        /** @var CoursePrerequisiteRecord $row */
        foreach (CoursePrerequisiteRecord::query()->where('course_id', $courseId->toString())->orderBy('id')->get() as $row) {
            $prerequisites[] = $row;
        }

        return $prerequisites;
    }

    /**
     * One prerequisite, one row: the table stays a plain list of edges.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function edges(Curriculum $curriculum): array
    {
        $edges = [];

        foreach ($curriculum->prerequisites() as $prerequisite) {
            foreach ($prerequisite->requiredLessons() as $requiredLesson) {
                $edges[] = [$prerequisite->lessonId()->toString(), $requiredLesson->toString()];
            }
        }

        return $edges;
    }
}
