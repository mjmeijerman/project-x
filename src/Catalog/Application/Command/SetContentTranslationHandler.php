<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Curriculum;
use Vakproef\Catalog\Domain\Event\ContentTranslated;
use Vakproef\Catalog\Domain\Exception\ContentNotFound;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\QuestionSetRepository;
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
 * Writes one localised field and publishes the field's whole set of locales.
 *
 * The write is refused when the thing it names is not part of this course: a lesson body
 * cannot be attached to a course the lesson does not belong to, and a translation row for
 * a question that does not exist cannot be created.
 */
final readonly class SetContentTranslationHandler implements CommandHandler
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
        if (! $command instanceof SetContentTranslation) {
            throw UnexpectedCommand::for(SetContentTranslation::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            ContentFields::assertWritable($command->entityType, $command->field);

            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            $this->assertBelongsToCourse($command, $course->curriculum());

            $this->translations->put($command->entityType, $command->entityId, $command->field, $command->locale, $command->value);

            $field = $this->translations->text($command->entityType, $command->entityId, $command->field);

            $event = new ContentTranslated(
                Id::generate(),
                $this->clock->now(),
                $course->id(),
                $command->entityType,
                $command->entityId,
                $command->field,
                $field->values(),
            );

            $this->outbox->record($event);

            return [$event];
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }

    private function assertBelongsToCourse(SetContentTranslation $command, Curriculum $curriculum): void
    {
        if ($command->entityType === ContentFields::COURSE) {
            if (! $command->entityId->equals($command->courseId)) {
                throw ContentNotFound::of($command->entityType, $command->entityId->toString());
            }

            return;
        }

        if ($command->entityType === ContentFields::LESSON) {
            if (! $curriculum->hasLesson($command->entityId)) {
                throw ContentNotFound::of($command->entityType, $command->entityId->toString());
            }

            return;
        }

        foreach ($this->sets->forCourse($command->courseId) as $set) {
            if ($this->owns($set, $command->entityType, $command->entityId)) {
                return;
            }
        }

        throw ContentNotFound::of($command->entityType, $command->entityId->toString());
    }

    private function owns(QuestionSet $set, string $entityType, Id $entityId): bool
    {
        foreach ($set->questions() as $question) {
            if ($entityType === ContentFields::QUESTION && $question->id()->equals($entityId)) {
                return true;
            }

            if ($entityType === ContentFields::OPTION) {
                foreach ($question->options() as $option) {
                    if ($option->id()->equals($entityId)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
