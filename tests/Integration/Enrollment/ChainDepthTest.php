<?php

declare(strict_types=1);

use Credentia\Enrollment\Application\Command\CompleteLesson;
use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Enrollment\Domain\Event\LessonCompleted;
use Credentia\Enrollment\Domain\Event\LessonCompletionRequested;
use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Exception\EventChainTooDeep;
use Credentia\Shared\Domain\Id;
use Illuminate\Support\Facades\Event;

it('reads the depth limit from configuration', function (): void {
    expect(config('events.chain_max_depth'))->toBe(3)
        ->and(app(ChainGuard::class)->maxDepth())->toBe(3);
});

it('throws when a listener dispatches the command that emits its own event again', function (): void {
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
