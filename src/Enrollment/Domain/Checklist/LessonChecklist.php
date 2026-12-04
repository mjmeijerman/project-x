<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Checklist;

use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggled;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * One learner's ticks on one lesson's checklist: the aggregate behind a checkbox.
 *
 * Ticks are stored per enrollment, per lesson and per item key, and the state is kept for
 * both answers - a ticked item and one this learner deliberately unticked - because "not
 * stored" and "unticked" are different things: the first falls back to what the author
 * wrote (`- [x]`), the second is the learner's own answer and wins over it.
 *
 * Two items with identical text share a key and therefore tick together. That is on
 * purpose: the author wrote one sentence twice, and inventing a per-occurrence key would
 * make the second copy a different task that a reader cannot tell apart from the first.
 * The fix is in the copy, not in the key.
 *
 * Nothing here counts: a tick is not progress, opens no exam and issues no certificate.
 * The enrollment aggregate does not read this, and a unit test keeps it that way.
 */
final class LessonChecklist
{
    /** @var array<string, bool> item key => ticked */
    private array $states;

    /** @var list<DomainEvent> */
    private array $events = [];

    /**
     * @param  array<string, bool>  $states
     */
    private function __construct(
        private readonly Id $enrollmentId,
        private readonly Id $lessonId,
        array $states,
    ) {
        $this->states = $states;
    }

    public static function fresh(Id $enrollmentId, Id $lessonId): self
    {
        return new self($enrollmentId, $lessonId, []);
    }

    /**
     * Rebuilds the ticks that are stored; it records nothing, because nothing new happened.
     *
     * @param  array<string, bool>  $states
     */
    public static function reconstitute(Id $enrollmentId, Id $lessonId, array $states): self
    {
        return new self($enrollmentId, $lessonId, $states);
    }

    /**
     * Sets one item to the state the learner submitted, and records a fact only when the
     * state actually changed.
     *
     * Idempotent on purpose: the same request replayed - a double click, a resubmitted
     * form, an outbox that delivers the same message twice - sets what is already set and
     * says nothing, so there is never a second row and never a second fact.
     */
    public function set(ChecklistItemKey $key, bool $checked, \DateTimeImmutable $at): void
    {
        $current = $this->states[$key->toString()] ?? null;

        if ($current === $checked) {
            return;
        }

        $this->states[$key->toString()] = $checked;

        $this->record(new LessonChecklistItemToggled(
            Id::generate(),
            $at,
            $this->enrollmentId,
            $this->lessonId,
            $key->toString(),
            $checked,
        ));
    }

    public function isTicked(ChecklistItemKey $key): bool
    {
        return $this->states[$key->toString()] ?? false;
    }

    /**
     * Whether this learner has said anything about this item, either way.
     */
    public function hasAnswered(ChecklistItemKey $key): bool
    {
        return array_key_exists($key->toString(), $this->states);
    }

    /**
     * @return array<string, bool>
     */
    public function states(): array
    {
        return $this->states;
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    /**
     * Hands the recorded fact events to the caller, and forgets them.
     *
     * @return list<DomainEvent>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}
