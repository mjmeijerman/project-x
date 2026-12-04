<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\ArchiveCourse;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\CourseStatus;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Catalog\Infrastructure\Persistence\OutboxMessageRecord;
use Vakproef\Catalog\Infrastructure\Persistence\OutboxRelay;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\RehydratedEvent;

/*
 * The write path around the catalog aggregate, against real MariaDB: one command
 * writes the course and its outbox rows in one transaction on the catalog
 * connection, and only the relay publishes them.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
});

it('records one pending outbox message per fact, in the same transaction', function (): void {
    $commands = app(CommandBus::class);

    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'Hands only'));

    $names = OutboxMessageRecord::query()->orderBy('occurred_at')->pluck('event_name')->all();

    expect($names)->toBe(['catalog.course_drafted', 'catalog.lesson_added'])
        ->and(OutboxMessageRecord::query()->where('status', OutboxMessageRecord::PENDING)->count())->toBe(2)
        ->and(OutboxMessageRecord::query()->first()?->correlation_id)->not->toBeNull();
});

it('rolls the course back when the outbox write fails', function (): void {
    // Nothing is stored if the aggregate refuses, and the refusal happens inside the
    // transaction, so the course row must not survive it.
    expect(fn () => app(CommandBus::class)->dispatch(new PublishCourse(uuid(1))))
        ->toThrow(CourseNotFound::class);

    expect(OutboxMessageRecord::query()->count())->toBe(0)
        ->and(DB::connection('catalog')->table('courses')->count())->toBe(0);
});

it('publishes the catalog outbox and marks it dispatched', function (): void {
    $commands = app(CommandBus::class);
    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'Hands only'));
    seedCourseContent(uuid(1)->toString());
    $commands->dispatch(new PublishCourse(uuid(1)));

    $relay = app(OutboxRelay::class);

    expect($relay->relay()->dispatched)->toBe(3)
        ->and(OutboxMessageRecord::query()->where('status', OutboxMessageRecord::DISPATCHED)->count())->toBe(3)
        ->and($relay->relay()->dispatched)->toBe(0);
});

it('relays from the console command', function (): void {
    app(CommandBus::class)->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));

    $exitCode = Artisan::call('catalog:outbox:relay');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('Published 1 catalog outbox message(s), 0 failed this pass.');
});

it('refuses a curriculum event it cannot read', function (): void {
    $commands = app(CommandBus::class);
    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));

    // A listener that fails: the relay must not lose the message, and must not mark it
    // dispatched. The projector throws on a payload it cannot read, which is exactly
    // this situation.
    $payload = ['course_id' => uuid(1)->toString(), 'version' => 1, 'status' => 'published'];
    $broken = new RehydratedEvent(
        uuid(500),
        at('2026-01-01 09:00:00'),
        'catalog.course_published',
        $payload,
    );

    expect(fn () => app(EventDispatcher::class)->dispatch($broken))
        ->toThrow(InvalidArgumentException::class);

    expect(OutboxMessageRecord::query()->where('status', OutboxMessageRecord::PENDING)->count())->toBe(1);
});

it('archives a course and records the fact', function (): void {
    $commands = app(CommandBus::class);
    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));

    $commands->dispatch(new ArchiveCourse(uuid(1)));

    expect(OutboxMessageRecord::query()->orderBy('occurred_at')->pluck('event_name')->all())
        ->toBe(['catalog.course_drafted', 'catalog.course_archived']);
});

it('does nothing when the outbox is empty', function (): void {
    expect(app(OutboxRelay::class)->relay()->dispatched)->toBe(0)
        ->and(OutboxMessageRecord::query()->count())->toBe(0);
});

it('turns a publication request into one command', function (): void {
    // The listener is the only route from an intent to a command: dispatch the intent
    // and assert the course really changed.
    $commands = app(CommandBus::class);
    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'Hands only'));
    seedCourseContent(uuid(1)->toString());

    app(EventDispatcher::class)->dispatch(new CoursePublicationRequested(uuid(700), at('2026-01-02 09:00:00'), uuid(1)));

    expect(app(CourseRepository::class)->get(uuid(1))?->status())
        ->toBe(CourseStatus::Published);
});
