<?php

declare(strict_types=1);

namespace App\Support;

use Vakproef\Shared\Domain\Account\Audience;

/**
 * One account that a set-password link may belong to: which door, which id, what to
 * call the person in the mail.
 */
final readonly class ResetTarget
{
    public function __construct(
        public Audience $audience,
        public string $id,
        public string $name,
    ) {}
}
