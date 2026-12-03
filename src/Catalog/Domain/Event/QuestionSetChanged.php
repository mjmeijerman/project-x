<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Catalog\Domain\Quiz\PassMark;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact event: a lesson quiz or the course's final exam now looks like this.
 *
 * One event for every write to a set - a question authored, removed, reordered, a pass
 * mark changed - because the consumer's question is "what is the set now", and answering
 * it with the whole snapshot keeps the projector a single upsert.
 */
final readonly class QuestionSetChanged implements DomainEvent
{
    /**
     * @param  list<Question>  $questions
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private Id $setId,
        private SetOwner $owner,
        private array $questions,
        private ?PassMark $passMark,
        private int $version,
    ) {}

    public function eventId(): Id
    {
        return $this->eventId;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function eventName(): string
    {
        return 'catalog.question_set_changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            ...QuestionSetPayload::snapshot(
                $this->setId,
                $this->courseId,
                $this->owner,
                $this->questions,
                $this->passMark,
                $this->version,
            ),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
