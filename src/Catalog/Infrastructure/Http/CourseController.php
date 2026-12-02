<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Http;

use Credentia\Catalog\Application\Query\FindCourse;
use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\Event\CourseArchivalRequested;
use Credentia\Catalog\Domain\Event\CourseCreationRequested;
use Credentia\Catalog\Domain\Event\CoursePublicationRequested;
use Credentia\Catalog\Domain\Event\LessonAdditionRequested;
use Credentia\Catalog\Domain\Exception\CourseNotFound;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Id;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Validates, authorises, dispatches exactly one intent event, answers with the end
 * of the chain. A command is never dispatched from here.
 */
final readonly class CourseController
{
    public function __construct(
        private EventDispatcher $events,
        private FindCourse $courses,
        private Clock $clock,
    ) {}

    public function store(StoreCourseRequest $request): JsonResponse
    {
        Gate::authorize('create', Course::class);

        /** @var array{code: string, title: string} $data */
        $data = $request->validated();

        $courseId = Id::generate();

        $this->events->dispatch(new CourseCreationRequested(
            Id::generate(),
            $this->clock->now(),
            $courseId,
            $data['code'],
            $data['title'],
        ));

        return $this->answer($courseId, 201);
    }

    public function addLesson(AddLessonRequest $request, string $course): JsonResponse
    {
        Gate::authorize('extend', Course::class);

        /** @var array{title: string} $data */
        $data = $request->validated();

        $courseId = Id::fromString($course);

        $this->events->dispatch(new LessonAdditionRequested(
            Id::generate(),
            $this->clock->now(),
            $courseId,
            Id::generate(),
            $data['title'],
        ));

        return $this->answer($courseId, 201);
    }

    public function publish(string $course): JsonResponse
    {
        Gate::authorize('publish', Course::class);

        $courseId = Id::fromString($course);

        $this->events->dispatch(new CoursePublicationRequested(
            Id::generate(),
            $this->clock->now(),
            $courseId,
        ));

        return $this->answer($courseId, 200);
    }

    public function archive(string $course): JsonResponse
    {
        Gate::authorize('archive', Course::class);

        $courseId = Id::fromString($course);

        $this->events->dispatch(new CourseArchivalRequested(
            Id::generate(),
            $this->clock->now(),
            $courseId,
        ));

        return $this->answer($courseId, 200);
    }

    /**
     * The response shows the end of the chain: the finder reads what the command just
     * wrote. A course that is not there is a 404, never a half-answer.
     */
    private function answer(Id $courseId, int $status): JsonResponse
    {
        $view = $this->courses->find($courseId) ?? throw CourseNotFound::withId($courseId);

        return new JsonResponse($view->toArray(), $status);
    }
}
