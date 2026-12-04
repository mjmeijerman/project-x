<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Outbox;

/**
 * What one publish attempt leaves on the outbox row.
 *
 * Three answers and no fourth: the fact left the context, the row will be tried again,
 * or the row is finished. Which one it is decided in one place (`OutboxPublishing`) and
 * applied by each context to its own table, so five relays cannot come to three
 * different conclusions about the same failure.
 *
 * A row that is finished keeps the reason *and* the code: the reason is what a listener
 * said, the code is what the rest of the instance calls that refusal. Both go into the
 * row's `last_error` - "course_not_published" in brackets - so the outbox page shows a
 * sentence a person can read and a developer still has the name to grep for.
 */
final readonly class OutboxOutcome
{
    public const PENDING = 'pending';

    public const DISPATCHED = 'dispatched';

    public const FAILED = 'failed';

    /** The code a failure that ran out of attempts is recorded with. */
    public const RETRY_LIMIT = 'retry_limit';

    private function __construct(
        public string $status,
        public int $attempts,
        public ?string $reason,
        public ?string $code,
        public ?\DateTimeImmutable $failedAt,
    ) {}

    public static function dispatched(int $attempts): self
    {
        return new self(self::DISPATCHED, $attempts, null, null, null);
    }

    public static function retried(int $attempts, string $reason, string $code): self
    {
        return new self(self::PENDING, $attempts, $reason, $code, null);
    }

    public static function failed(int $attempts, string $reason, string $code, \DateTimeImmutable $at): self
    {
        return new self(self::FAILED, $attempts, $reason, $code, $at);
    }

    public function isDispatched(): bool
    {
        return $this->status === self::DISPATCHED;
    }

    /**
     * The columns one attempt writes, in the shape every outbox row has.
     *
     * @return array{status: string, attempts: int, last_error: string|null, failed_at: string|null}
     */
    public function attributes(): array
    {
        return [
            'status' => $this->status,
            'attempts' => $this->attempts,
            'last_error' => $this->lastErrorMessage(),
            'failed_at' => $this->failedAt?->format('Y-m-d H:i:s'),
        ];
    }

    private function lastErrorMessage(): ?string
    {
        if ($this->reason === null) {
            return null;
        }

        return $this->code === null ? $this->reason : sprintf('%s (%s)', $this->reason, $this->code);
    }
}
