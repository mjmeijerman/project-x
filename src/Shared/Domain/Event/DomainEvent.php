<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Event;

use Credentia\Shared\Domain\Id;

/**
 * Something that happened, named in the past tense.
 *
 * The shape is deliberately primitive - an identity, a moment, a name and a
 * payload of scalars - so the event can leave its context through the outbox
 * without carrying an entity, an Eloquent model or any framework type.
 */
interface DomainEvent
{
    public function eventId(): Id;

    public function occurredAt(): \DateTimeImmutable;

    public function eventName(): string;

    /**
     * @return array<string, mixed>
     */
    public function payload(): array;
}
