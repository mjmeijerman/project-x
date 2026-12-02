<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

use Vakproef\Shared\Domain\Id;

/**
 * The learner an enrollment belongs to.
 *
 * Only the identity lives here: everything else about a person belongs to the
 * identity context, not to Enrollment.
 */
final readonly class Learner
{
    public function __construct(private Id $id) {}

    public function id(): Id
    {
        return $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->id->equals($other->id);
    }
}
