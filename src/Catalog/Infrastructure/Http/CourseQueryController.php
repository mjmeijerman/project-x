<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Http;

use Credentia\Catalog\Application\Query\FindCourse;
use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\Exception\CourseNotFound;
use Credentia\Shared\Domain\Id;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Reads are queries: no event, no command, straight from the finder.
 */
final readonly class CourseQueryController
{
    public function __construct(private FindCourse $courses) {}

    public function show(string $course): JsonResponse
    {
        Gate::authorize('view', Course::class);

        $courseId = Id::fromString($course);

        $view = $this->courses->find($courseId) ?? throw CourseNotFound::withId($courseId);

        return new JsonResponse($view->toArray(), 200);
    }
}
