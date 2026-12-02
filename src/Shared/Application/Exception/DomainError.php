<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Exception;

/**
 * What a domain refusal looks like from outside: one code a machine reads, one
 * sentence a person reads, and the HTTP status the caller gets.
 */
final readonly class DomainError
{
    public function __construct(
        public string $code,
        public string $message,
        public int $status,
    ) {}

    /**
     * The response body both the API and the panel answer with: the code field keeps
     * its name, the sentence is added next to it.
     *
     * @return array{error: string, message: string}
     */
    public function toArray(): array
    {
        return ['error' => $this->code, 'message' => $this->message];
    }
}
