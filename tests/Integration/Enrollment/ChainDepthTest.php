<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Vakproef\Enrollment\Application\Command\CompleteLesson;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Event\LessonCompleted;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Shared\Application\ChainGuard;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Exception\EventChainTooDeep;
use Vakproef\Shared\Domain\Id;

it('reads the depth limit from configuration', function (): void {
    expect(config('events.chain_max_depth'))->toBe(3)
        ->and(app(ChainGuard::class)->maxDepth())->toBe(3);
});

it('throws when a listener dispatches the command that emits its own event again', function (): void {
    // The lesson must have no quiz, or the completion stops on LessonRequiresQuiz before
    // the chain can get deep. The Functional suite commits its rows (it has no
    // transaction to roll back), so a question set another test seeded for this lesson is
    // still here on this worker; the helper below is how this repository empties a
    // context's schema.
    emptyEnrollmentSchema();

    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    // The cycle: every LessonCompleted dispatches CompleteLesson for the same lesson.
    Event::listen(LessonCompleted::class, function (DomainEvent $event): void {
        app(CommandBus::class)->dispatch(new CompleteLesson(
            Id::fromString((string) $event->payload()['enrollment_id']),
            Id::fromString((string) $event->payload()['lesson_id']),
        ));
    });

    expect(fn () => app(EventDispatcher::class)->dispatch(
        new LessonCompletionRequested(uuid(90), at('2026-01-02 10:00:00'), uuid(1), uuid(10)),
    ))->toThrow(EventChainTooDeep::class);

    expect(app(ChainGuard::class)->depth())->toBe(0);
});
