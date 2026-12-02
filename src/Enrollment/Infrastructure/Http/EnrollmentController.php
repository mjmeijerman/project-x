<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Http;

use Vakproef\Enrollment\Application\Query\FindEnrollment;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\Event\EnrollmentRequested;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Validates, authorises, dispatches exactly one intent event, answers with the end
 * of the chain. A command is never dispatched from here.
 */
final readonly class EnrollmentController
{
    public function __construct(
        private EventDispatcher $events,
        private FindEnrollment $enrollments,
        private Clock $clock,
    ) {}

    public function store(StoreEnrollmentRequest $request): JsonResponse
    {
        Gate::authorize('enroll', Enrollment::class);

        /** @var array{learner_id: string, learner_name: string, course_id: string} $data */
        $data = $request->validated();

        $enrollmentId = Id::generate();

        $this->events->dispatch(new EnrollmentRequested(
            Id::generate(),
            $this->clock->now(),
            $enrollmentId,
            Id::fromString($data['learner_id']),
            $data['learner_name'],
            Id::fromString($data['course_id']),
        ));

        $view = $this->enrollments->find($enrollmentId);

        return new JsonResponse($view?->toArray(), $view === null ? 500 : 201);
    }

    public function completeLesson(CompleteLessonRequest $request, string $enrollment, string $lesson): JsonResponse
    {
        Gate::authorize('completeLesson', Enrollment::class);

        $enrollmentId = Id::fromString($enrollment);

        $this->events->dispatch(new LessonCompletionRequested(
            Id::generate(),
            $this->clock->now(),
            $enrollmentId,
            Id::fromString($lesson),
        ));

        $view = $this->enrollments->find($enrollmentId);

        return new JsonResponse($view?->toArray(), $view === null ? 404 : 200);
    }
}
