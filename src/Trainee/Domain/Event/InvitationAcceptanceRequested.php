<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\InvitationToken;

/**
 * Intent: the person holding the link chose a password.
 *
 * It carries the plaintext password to the one listener that turns it into a hash, so
 * `payload()` - the shape a log or an outbox would keep - carries the token's hash and
 * nothing else. An intent event never leaves the process and is never persisted.
 */
final readonly class InvitationAcceptanceRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private InvitationToken $token,
        private string $password,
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
        return 'trainee.invitation_acceptance_requested';
    }

    public function token(): InvitationToken
    {
        return $this->token;
    }

    public function password(): string
    {
        return $this->password;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'token_hash' => $this->token->hash(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
