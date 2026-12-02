<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Credentia\Catalog\Application\Query\CourseView;
use Credentia\Catalog\Application\Query\FindCourse;
use Credentia\Catalog\Domain\CourseRepository;
use Credentia\Shared\Domain\Id;

final readonly class RepositoryCourseFinder implements FindCourse
{
    public function __construct(private CourseRepository $courses) {}

    public function find(Id $courseId): ?CourseView
    {
        $course = $this->courses->get($courseId);

        if ($course === null) {
            return null;
        }

        $lessons = [];

        foreach ($course->curriculum()->lessons() as $lesson) {
            $lessons[] = [
                'id' => $lesson->id()->toString(),
                'title' => $lesson->title(),
                'position' => $lesson->position(),
            ];
        }

        $prerequisites = [];

        foreach ($course->curriculum()->prerequisites() as $prerequisite) {
            $required = [];

            foreach ($prerequisite->requiredLessons() as $requiredLesson) {
                $required[] = $requiredLesson->toString();
            }

            $prerequisites[] = [
                'lesson_id' => $prerequisite->lessonId()->toString(),
                'required_lesson_ids' => $required,
            ];
        }

        return new CourseView(
            $course->id()->toString(),
            $course->code()->toString(),
            $course->title(),
            $course->status()->value,
            $lessons,
            $prerequisites,
        );
    }
}
