<?php

declare(strict_types=1);

namespace Tests\Support;

use Credentia\Shared\Domain\Command\Command;

final readonly class CyclicCommand implements Command
{
    public function commandName(): string
    {
        return 'test.cyclic_command';
    }
}
