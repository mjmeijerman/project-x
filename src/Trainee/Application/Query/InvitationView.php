<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Query;

/**
 * What the choose-your-password page knows before anyone types: who was invited, and
 * whether this link can still be used.
 */
final readonly class InvitationView
{
    public const READY = 'ready';

    public const EXPIRED = 'expired';

    public const USED = 'used';

    public function __construct(
        public string $traineeId,
        public string $name,
        public string $email,
        public string $state,
        public ?string $expiresAt,
        public ?string $courseId = null,
    ) {}

    public function isReady(): bool
    {
        return $this->state === self::READY;
    }
}
