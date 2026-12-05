<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Vakproef\Enrollment\Application\CourseCurriculum;
use Vakproef\Enrollment\Application\Query\FindEnrollment;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\Event\EnrollmentRequested;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Enrollment\Domain\Exception\CourseNotFound;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotFound;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;

/**
 * Validates, authorises, dispatches exactly one intent event, answers with the end
 * of the chain. A command is never dispatched from here.
 */
final readonly class EnrollmentController
{
    public function __construct(
        private EventDispatcher $events,
        private FindEnrollment $enrollments,
        private CourseCurriculum $curricula,
        private Clock $clock,
    ) {}

    public function store(StoreEnrollmentRequest $request): JsonResponse
    {
        /** @var array{learner_id: string, learner_name: string, course_id: string} $data */
        $data = $request->validated();

        // Authorised after validation, because the rule needs the learner id the body
        // names: a learner's token may enrol that learner and nobody else.
        Gate::authorize('enroll', [Enrollment::class, $data['learner_id']]);

        // An id Catalog never issued is a course that does not exist (PW-09), read before
        // the write the way completeLesson reads its enrolment: the projection holds draft
        // and archived rows too, so a miss is not "not published yet" - that is a row
        // saying so, and the rule answers 409 for it. Dispatching first and reading the
        // refusal afterwards is what answered 409 for an identifier nobody had issued.
        $courseId = Id::fromString($data['course_id']);

        if (! $this->curricula->knows($courseId)) {
            throw CourseNotFound::withId($courseId);
        }

        $enrollmentId = Id::generate();

        $this->events->dispatch(new EnrollmentRequested(
            Id::generate(),
            $this->clock->now(),
            $enrollmentId,
            Id::fromString($data['learner_id']),
            $data['learner_name'],
            $courseId,
        ));

        $view = $this->enrollments->find($enrollmentId);

        return new JsonResponse($view?->toArray(), $view === null ? 500 : 201);
    }

    public function completeLesson(CompleteLessonRequest $request, string $enrollment, string $lesson): JsonResponse
    {
        $enrollmentId = Id::fromString($enrollment);

        // The enrolment is read before the intent is dispatched, because the owner is the
        // question: a learner's token may only move its own learner forward. Somebody
        // else's enrolment is answered exactly like an id that was never issued, so this
        // route cannot be used to find out which ids exist - and the lesson is not
        // completed for a stranger on the way to that answer.
        $before = $this->enrollments->find($enrollmentId);

        if ($before === null || ! Gate::allows('completeLesson', [Enrollment::class, $before->learnerId])) {
            throw EnrollmentNotFound::withId($enrollmentId);
        }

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
