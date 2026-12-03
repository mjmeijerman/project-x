<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\Content\LessonDetail;
use Vakproef\Catalog\Domain\Content\LessonDetails;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Event\LessonDetailed;
use Vakproef\Catalog\Domain\Exception\ContentNotFound;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Records how long a lesson takes, on the lesson's row, and says so out loud so a
 * trainee's page can show it without asking this context.
 */
final readonly class SetLessonDetailHandler implements CommandHandler
{
    public function __construct(
        private CourseRepository $courses,
        private LessonDetails $details,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof SetLessonDetail) {
            throw UnexpectedCommand::for(SetLessonDetail::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            if (! $course->curriculum()->hasLesson($command->lessonId)) {
                throw ContentNotFound::of('lesson', $command->lessonId->toString());
            }

            $detail = LessonDetail::ofMinutes($command->minutes);

            $this->details->put($course->id(), $command->lessonId, $detail);

            $event = new LessonDetailed(
                Id::generate(),
                $this->clock->now(),
                $course->id(),
                $command->lessonId,
                $detail->minutes(),
            );

            $this->outbox->record($event);

            return [$event];
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}
