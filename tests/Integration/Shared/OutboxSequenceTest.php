<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Catalog\Infrastructure\Persistence\OutboxRelay;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\DomainEvent;

/*
 * The order the outbox applies facts in.
 *
 * `occurred_at` is a business timestamp with one-second resolution, so two facts
 * recorded inside one second share a value and cannot be sorted by it. Insertion order
 * is the order the aggregate recorded them, and the monotonic `sequence` column is what
 * says so. Both halves are here: the relay publishes in insertion order when the clock
 * cannot tell the facts apart, and the projection ends on the last written value instead
 * of on whichever row the database happened to hand over first.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    // Every fact in this file is written on the same second, which is the situation that
    // used to leave the order to chance.
    frozenClock('2026-01-01 09:00:00');
});

/**
 * An event dispatcher that records the names of what the relay hands it, in order, and
 * projects nothing: these tests are about the relay's sort, not about its listeners.
 *
 * @return EventDispatcher&object{names: list<string>}
 */
function recordingDispatcher(): EventDispatcher
{
    $recorder = new class implements EventDispatcher
    {
        /** @var list<string> */
        public array $names = [];

        public function dispatch(DomainEvent $event): void
        {
            $this->names[] = $event->eventName();
        }

        public function depth(): int
        {
            return 0;
        }
    };

    app()->instance(EventDispatcher::class, $recorder);

    return $recorder;
}

it('publishes two facts recorded in the same second in the order they were written', function (): void {
    $commands = app(CommandBus::class);

    // Two facts, one second: the clock cannot order them, the sequence can.
    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'Hands only'));

    $timestamps = DB::connection('catalog')->table('catalog_outbox_messages')->pluck('occurred_at')->unique();

    expect($timestamps)->toHaveCount(1);

    $recorder = recordingDispatcher();

    app(OutboxRelay::class)->relay();

    expect($recorder->names)->toBe(['catalog.course_drafted', 'catalog.lesson_added']);
});

it('applies a backlog written in one second in insertion order, so the projection holds the last value', function (): void {
    $commands = app(CommandBus::class);

    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'Hands only'));
    seedCourseContent(uuid(1)->toString());
    $commands->dispatch(new PublishCourse(uuid(1)));

    // Draft, lesson and publication land in the same second: without a sequence the
    // enrollment projection could end on "draft" while the panel says the course is
    // published, and the trainee's course page would be missing.
    $timestamps = DB::connection('catalog')->table('catalog_outbox_messages')->pluck('occurred_at')->unique();

    expect($timestamps)->toHaveCount(1);

    app(OutboxRelay::class)->relay();

    $curriculum = DB::connection('enrollment')->table('course_curriculum')
        ->where('course_id', uuid(1)->toString())
        ->first();

    expect($curriculum)->not->toBeNull()
        ->and($curriculum?->status)->toBe('published');
});

it('relays in insertion order even when a later row carries an earlier business timestamp', function (): void {
    $commands = app(CommandBus::class);

    // The second fact is *older* by the clock and still written later: insertion order
    // wins, because that is the order in which the aggregate changed.
    $commands->dispatch(new CreateCourse(uuid(1), 'BLS-2026', 'Basic life support', at('2026-06-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'Hands only'));

    $recorder = recordingDispatcher();

    app(OutboxRelay::class)->relay();

    expect($recorder->names)->toBe(['catalog.course_drafted', 'catalog.lesson_added'])
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->whereNull('sequence')->count())->toBe(0);
});
