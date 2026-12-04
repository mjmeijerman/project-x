<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: switch from the method this admin has to the one they chose.
 *
 * It arrives only after the current method's code was verified, which is a query and
 * therefore not part of this event: the event is the write, and the write happens once
 * the old factor has proved itself.
 */
final readonly class AdminTwoFactorMethodChangeRequested implements DomainEvent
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
        return 'admin.two_factor_method_change_requested';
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
