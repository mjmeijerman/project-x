<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Http;

use Credentia\Enrollment\Application\Query\FindEnrollment;
use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\Event\EnrollmentRequested;
use Credentia\Enrollment\Domain\Event\LessonCompletionRequested;
use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Id;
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

        /** @var array{learner_id: string, course_id: string, curriculum: list<string>, prerequisites?: list<array{lesson_id: string, required_lesson_ids: list<string>}>} $data */
        $data = $request->validated();

        $enrollmentId = Id::generate();

        $this->events->dispatch(new EnrollmentRequested(
            Id::generate(),
            $this->clock->now(),
            $enrollmentId,
            Id::fromString($data['learner_id']),
            Id::fromString($data['course_id']),
            array_map(Id::fromString(...), array_values($data['curriculum'])),
            $this->prerequisitesFrom($data['prerequisites'] ?? []),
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

    /**
     * @param  list<array{lesson_id: string, required_lesson_ids: list<string>}>  $rows
     * @return list<Prerequisite>
     */
    private function prerequisitesFrom(array $rows): array
    {
        $prerequisites = [];

        foreach ($rows as $row) {
            $prerequisites[] = new Prerequisite(
                Id::fromString($row['lesson_id']),
                array_map(Id::fromString(...), array_values($row['required_lesson_ids'])),
            );
        }

        return $prerequisites;
    }
}
