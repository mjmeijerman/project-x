<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Http;

use Vakproef\Catalog\Application\Query\FindCourse;
use Vakproef\Catalog\Domain\Course;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Shared\Domain\Id;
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
