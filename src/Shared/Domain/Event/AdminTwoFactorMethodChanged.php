<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: the admin's second factor is now this method and not the other one.
 *
 * One row, one method. The old secret is gone in the same UPDATE, so "switch to mail"
 * is also "stop accepting codes from the old app" - a switch that left the previous
 * factor working would be two doors where the account asked for one.
 */
final readonly class AdminTwoFactorMethodChanged implements DomainEvent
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
        return 'admin.two_factor_method_changed';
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
