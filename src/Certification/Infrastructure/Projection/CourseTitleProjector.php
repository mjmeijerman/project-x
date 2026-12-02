<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Projection;

use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Event\RehydratedEvent;

/**
 * Keeps the title this instance last heard for a course, so a certificate can carry it
 * without Certification ever calling Catalog.
 *
 * catalog.course_drafted is the only fact that carries a title, and a course has no
 * rename in Catalog: the id is stable for the life of the course, so the first title
 * this instance hears is the title the course has.
 */
final readonly class CourseTitleProjector
{
    private const NAMES = ['catalog.course_drafted'];

    public function __construct(
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function handle(RehydratedEvent $event): void
    {
        if (! in_array($event->eventName(), self::NAMES, true)) {
            return;
        }

        $payload = $event->payload();
        $courseId = $payload['course_id'] ?? null;
        $title = $payload['title'] ?? null;

        if (! is_string($courseId) || ! is_string($title)) {
            throw new \InvalidArgumentException('A catalog course_drafted event has no string course_id and title.');
        }

        $this->transactions->transactional(function () use ($event, $courseId, $title): void {
            CourseTitleRecord::query()->updateOrCreate(
                ['course_id' => $courseId],
                [
                    'title' => $title,
                    'source_event_id' => $event->eventId()->toString(),
                    'updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
                ],
            );
        });
    }
}
