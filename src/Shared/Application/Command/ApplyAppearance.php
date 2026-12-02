<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Command;

use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Theme\ThemeTokens;

/**
 * Dispatched by the listener on AppearanceChangeRequested, and by nothing else.
 */
final readonly class ApplyAppearance implements Command
{
    public function __construct(
        public string $instance,
        public ThemeTokens $tokens,
    ) {}

    public function commandName(): string
    {
        return 'shared.apply_appearance';
    }
}
