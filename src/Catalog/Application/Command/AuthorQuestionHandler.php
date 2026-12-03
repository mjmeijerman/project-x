<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Exception\ContentNotFound;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Catalog\Domain\Exception\InvalidQuestion;
use Vakproef\Catalog\Domain\Quiz\Option;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\QuestionSetRepository;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * Writes one question into a lesson's quiz or into the course's final exam.
 *
 * Whether it is a question at all - two to five options, exactly one correct, text in
 * every locale - is decided by the aggregate; this handler only turns the form's arrays
 * into the objects that decide it, and stores the text in the same transaction.
 */
final readonly class AuthorQuestionHandler implements CommandHandler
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
        if (! $command instanceof AuthorQuestion) {
            throw UnexpectedCommand::for(AuthorQuestion::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            $owner = SetOwner::of($command->ownerType, $command->ownerId);

            if ($owner->isExam() && ! $owner->id()->equals($course->id())) {
                throw ContentNotFound::of($owner->type(), $owner->id()->toString());
            }

            if (! $owner->isExam() && ! $course->curriculum()->hasLesson($owner->id())) {
                throw ContentNotFound::of($owner->type(), $owner->id()->toString());
            }

            $set = $this->sets->get($owner) ?? QuestionSet::open(Id::generate(), $course->id(), $owner);

            $options = [];

            foreach ($command->options as $index => $option) {
                $options[] = new Option(
                    $this->idFrom($option['option_id'] ?? null),
                    $index + 1,
                    TranslatedText::of($option['label']),
                    $option['correct'] ?? false,
                );
            }

            $set->author(
                $command->questionId,
                TranslatedText::of($command->prompt),
                TranslatedText::of($command->explanation),
                $options,
                $this->clock->now(),
            );

            $this->sets->save($set);
            $this->storeText($command, $set);

            $events = $set->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return $events;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }

    private function storeText(AuthorQuestion $command, QuestionSet $set): void
    {
        foreach ($set->questions() as $question) {
            if (! $question->id()->equals($command->questionId)) {
                continue;
            }

            foreach (Locale::SHIPPED as $locale) {
                $prompt = $command->prompt[$locale] ?? null;

                if ($prompt !== null) {
                    $this->translations->put(ContentFields::QUESTION, $question->id(), 'prompt', $locale, $prompt);
                }

                $explanation = $command->explanation[$locale] ?? null;

                if ($explanation !== null) {
                    $this->translations->put(ContentFields::QUESTION, $question->id(), 'explanation', $locale, $explanation);
                }
            }

            foreach ($question->options() as $index => $option) {
                $label = $command->options[$index]['label'] ?? [];

                foreach (Locale::SHIPPED as $locale) {
                    if (isset($label[$locale])) {
                        $this->translations->put(ContentFields::OPTION, $option->id(), 'label', $locale, $label[$locale]);
                    }
                }
            }
        }
    }

    private function idFrom(mixed $value): Id
    {
        if (! is_string($value) || $value === '') {
            throw InvalidQuestion::because('Every option needs an id, and the id cannot be chosen later.');
        }

        return Id::fromString($value);
    }
}
