<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: this admin finished the enrolment step - the app confirmed the clock, or the
 * mailed code was typed - and is asking for the factor to be recorded.
 *
 * The secret and the recovery-code hashes travel with the event because the write is
 * one UPDATE; they stay out of payload(), which is what reaches the outbox, a log line
 * and the operator's outbox page. An event that exists so a row can be written must not
 * also be a copy of the row's secrets.
 */
final readonly class AdminTwoFactorEnrolmentRequested implements DomainEvent
{
    /**
     * @param  list<string>  $recoveryCodeHashes
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
        private TwoFactorMethod $method,
        private ?string $secret,
        private \DateTimeImmutable $confirmedAt,
        private array $recoveryCodeHashes,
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
        return 'admin.two_factor_enrolment_requested';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    public function method(): TwoFactorMethod
    {
        return $this->method;
    }

    public function secret(): ?string
    {
        return $this->secret;
    }

    public function confirmedAt(): \DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    /**
     * @return list<string>
     */
    public function recoveryCodeHashes(): array
    {
        return $this->recoveryCodeHashes;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'method' => $this->method->value,
            'confirmed_at' => $this->confirmedAt->format(\DATE_ATOM),
        ];
    }
}
