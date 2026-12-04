<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Outbox;

/**
 * What one relay pass did, in the two numbers an operator and a console line need.
 *
 * `failed` counts the messages that did not publish on this pass - the refusal that is
 * now final and the failure that will be tried again alike - because the question the
 * line answers is "did this pass leave anything behind". The state of a row, final or
 * not, is on the row.
 */
final readonly class RelayReport
{
    public function __construct(
        public int $dispatched = 0,
        public int $failed = 0,
        public ?OutboxFailure $firstFailure = null,
    ) {}

    public function withDispatched(): self
    {
        return new self($this->dispatched + 1, $this->failed, $this->firstFailure);
    }

    public function withFailure(OutboxFailure $failure): self
    {
        return new self($this->dispatched, $this->failed + 1, $this->firstFailure ?? $failure);
    }
}
