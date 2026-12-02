<?php

declare(strict_types=1);

namespace Credentia\Shared\Application;

use Credentia\Shared\Domain\Command\Command;

interface CommandHandler
{
    public function handle(Command $command): void;
}
