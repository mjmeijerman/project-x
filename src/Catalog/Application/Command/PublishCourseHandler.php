<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\Content\PublicationReadiness;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Catalog\Domain\Quiz\QuestionSetRepository;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

/**
 * Publishes the course; from here on Enrollment may enrol learners in it.
 *
 * A course that is not fully translated in every shipped locale is refused here, by a
 * domain rule reading the stored text: the panel is not the only way in, so the rule
 * cannot live in the panel.
 *
 * All-or-nothing: the course row and its outbox messages share one transaction on
 * the catalog connection. The fact events are dispatched after the commit.
 */
final readonly class PublishCourseHandler implements CommandHandler
{
    public function __construct(
        private CourseRepository $courses,
        private QuestionSetRepository $sets,
        private ContentTranslations $translations,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof PublishCourse) {
            throw UnexpectedCommand::for(PublishCourse::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            // "Nothing to publish" is the aggregate's answer, and a more useful one than
            // "the content is incomplete": ask it first, and only a course that could be
            // published is checked for its translations.
            if ($course->canBePublished()) {
                PublicationReadiness::assertPublishable(
                    $course->id(),
                    $course->curriculum(),
                    $this->sets->forCourse($course->id()),
                    $this->translations,
                );
            }

            $course->publish($this->clock->now());

            $this->courses->save($course);

            $events = $course->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return $events;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}
