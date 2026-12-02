<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application;

use Vakproef\Shared\Domain\Command\Command;

interface CommandBus
{
    public function dispatch(Command $command): void;
}
