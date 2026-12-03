<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Projection;

use Vakproef\Enrollment\Infrastructure\Persistence\ProcessedEventRecord;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\RehydratedEvent;

/**
 * Turns a relayed Catalog fact into a row in Enrollment's own schema.
 *
 * Three rules, and each one has a test:
 * - only the relay gets here: the projector listens for a rehydrated message, not
 *   for Catalog's event class, so the in-request dispatch cannot shortcut the outbox;
 * - the same event id twice applies once;
 * - an event older than the row already stored is ignored, so a re-ordered delivery
 *   cannot roll a curriculum back.
 */
final readonly class CourseCurriculumProjector
{
    /**
     * The event names whose payload is a full curriculum. Anything else on the relay
     * (Enrollment's own facts included) passes straight through.
     *
     * @var list<string>
     */
    private const NAMES = [
        'catalog.course_published',
        'catalog.lesson_added',
        'catalog.course_archived',
    ];

    /**
     * The one event that carries a title and nothing else worth projecting. It is
     * handled apart from the curricula above: it must not overwrite a lesson list
     * with an empty one, and a re-ordered delivery must not blank a title either.
     */
    private const TITLE_EVENT = 'catalog.course_drafted';

    public function __construct(
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function handle(RehydratedEvent $event): void
    {
        if ($event->eventName() === self::TITLE_EVENT) {
            $this->title($event);

            return;
        }

        if (! in_array($event->eventName(), self::NAMES, true)) {
            return;
        }

        $payload = $event->payload();

        $courseId = self::text($payload, 'course_id');
        $version = self::number($payload, 'version');
        $status = self::text($payload, 'status');
        $lessons = self::rows($payload, 'lessons');
        $prerequisites = self::rows($payload, 'prerequisites');

        $this->transactions->transactional(function () use ($event, $courseId, $version, $status, $lessons, $prerequisites): void {
            $fresh = ProcessedEventRecord::query()->insertOrIgnore([
                'event_id' => $event->eventId()->toString(),
                'processed_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            if ($fresh === 0) {
                return;
            }

            $stored = CourseCurriculumRecord::query()->find($courseId);

            if ($stored instanceof CourseCurriculumRecord && (int) $stored->version >= $version) {
                return;
            }

            CourseCurriculumRecord::query()->updateOrCreate(
                ['course_id' => $courseId],
                [
                    'version' => $version,
                    'status' => $status,
                    'lessons' => $lessons,
                    'prerequisites' => $prerequisites,
                    'source_event_id' => $event->eventId()->toString(),
                    'updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
                ],
            );
        });
    }

    /**
     * A drafted course is not enrollable, so it writes a title and no curriculum: the
     * row keeps version 0 and status "draft" until Catalog says it is published, which
     * wins on version like any other fact.
     */
    private function title(RehydratedEvent $event): void
    {
        $payload = $event->payload();

        $courseId = self::text($payload, 'course_id');
        $title = self::text($payload, 'title');

        $this->transactions->transactional(function () use ($event, $courseId, $title): void {
            $fresh = ProcessedEventRecord::query()->insertOrIgnore([
                'event_id' => $event->eventId()->toString(),
                'processed_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            if ($fresh === 0) {
                return;
            }

            $stored = CourseCurriculumRecord::query()->find($courseId);

            if ($stored instanceof CourseCurriculumRecord) {
                // Never clobber a curriculum that already arrived: only the name.
                CourseCurriculumRecord::query()->where('course_id', $courseId)->update(['title' => $title]);

                return;
            }

            CourseCurriculumRecord::query()->create([
                'course_id' => $courseId,
                'version' => 0,
                'status' => 'draft',
                'title' => $title,
                'lessons' => [],
                'prerequisites' => [],
                'source_event_id' => $event->eventId()->toString(),
                'updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function text(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        if (! is_string($value)) {
            throw new \InvalidArgumentException(sprintf('A catalog curriculum event has no string "%s".', $key));
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function number(array $payload, string $key): int
    {
        $value = $payload[$key] ?? null;

        if (! is_int($value) && ! is_string($value)) {
            throw new \InvalidArgumentException(sprintf('A catalog curriculum event has no number "%s".', $key));
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private static function rows(array $payload, string $key): array
    {
        $value = $payload[$key] ?? null;

        if (! is_array($value)) {
            throw new \InvalidArgumentException(sprintf('A catalog curriculum event has no list "%s".', $key));
        }

        $rows = [];

        foreach ($value as $row) {
            if (! is_array($row)) {
                throw new \InvalidArgumentException(sprintf('Every "%s" entry of a catalog curriculum event is an object.', $key));
            }

            $rows[] = $row;
        }

        return $rows;
    }
}
