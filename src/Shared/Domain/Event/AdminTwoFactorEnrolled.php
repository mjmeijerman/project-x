<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: this admin's second factor exists, as of this moment.
 *
 * Method and moment, no secret: the fact that a factor was enrolled is what an operator
 * needs ("why is this account asking for a code"), and the secret is the one thing that
 * must not be readable in an outbox page.
 */
final readonly class AdminTwoFactorEnrolled implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
        private TwoFactorMethod $method,
        private \DateTimeImmutable $confirmedAt,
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
        return 'admin.two_factor_enrolled';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    public function method(): TwoFactorMethod
    {
        return $this->method;
    }

    public function confirmedAt(): \DateTimeImmutable
    {
        return $this->confirmedAt;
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
