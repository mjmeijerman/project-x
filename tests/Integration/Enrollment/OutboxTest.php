<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vakproef\Enrollment\Application\Command\CompleteLesson;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Event\LessonCompleted;
use Vakproef\Enrollment\Infrastructure\Persistence\IdempotentEventConsumer;
use Vakproef\Enrollment\Infrastructure\Persistence\OutboxRelay;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Domain\Event\DomainEvent;

/*
 * The outbox is what makes a fact event survivable: written with the aggregate,
 * never without it, published once, and consumed at most once.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();

    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();
});

it('writes the outbox row in the transaction of the aggregate change', function (): void {
    $correlationId = app(CorrelationContext::class)->start();

    app(CommandBus::class)->dispatch(new CompleteLesson(uuid(1), uuid(10)));

    $message = DB::connection('enrollment')->table('outbox_messages')->first();

    expect($message)->not->toBeNull()
        ->and($message?->event_name)->toBe('enrollment.lesson_completed')
        ->and($message?->status)->toBe('pending')
        ->and($message?->correlation_id)->toBe($correlationId->toString())
        ->and(DB::connection('enrollment')->table('outbox_messages')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(1);
});

it('leaves no outbox row when the command rolls back', function (): void {
    expect(function (): void {
        DB::connection('enrollment')->transaction(function (): void {
            app(CommandBus::class)->dispatch(new CompleteLesson(uuid(1), uuid(10)));

            throw new RuntimeException('the caller rolls the whole step back');
        });
    })->toThrow(RuntimeException::class);

    expect(DB::connection('enrollment')->table('outbox_messages')->count())->toBe(0)
        ->and(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(0);
});

it('marks a relayed message dispatched and keeps the others pending', function (): void {
    app(CommandBus::class)->dispatch(new CompleteLesson(uuid(1), uuid(10)));

    expect(app(OutboxRelay::class)->relay()->dispatched)->toBe(1)
        ->and(DB::connection('enrollment')->table('outbox_messages')->where('status', 'dispatched')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('outbox_messages')->where('status', 'pending')->count())->toBe(0);
});

it('relays through the console command', function (): void {
    app(CommandBus::class)->dispatch(new CompleteLesson(uuid(1), uuid(10)));

    expect(Artisan::call('outbox:relay'))->toBe(0)
        ->and(Artisan::output())->toContain('Published 1 outbox message(s), 0 failed this pass.');
});

it('applies a re-delivered event only once', function (): void {
    $applied = 0;

    Event::listen(LessonCompleted::class, function (DomainEvent $event) use (&$applied): void {
        $applied++;
    });

    $event = new LessonCompleted(uuid(90), at('2026-01-02 10:00:00'), uuid(1), uuid(10));
    $consumer = app(IdempotentEventConsumer::class);

    expect($consumer->consume($event))->toBeTrue()
        ->and($consumer->consume($event))->toBeFalse()
        ->and($applied)->toBe(1)
        ->and(DB::connection('enrollment')->table('processed_events')->count())->toBe(1);
});
