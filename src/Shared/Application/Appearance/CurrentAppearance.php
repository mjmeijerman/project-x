<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Appearance;

use Credentia\Shared\Domain\Appearance\AppearanceRepository;
use Credentia\Shared\Domain\Instance\Instance;
use Credentia\Shared\Domain\Theme\ThemeTokens;

/**
 * The token set this instance renders with: the saved row, or the shipped values
 * when nobody has saved one.
 *
 * That fallback is the whole upgrade path (ADR-0005, extended to the theme by
 * ADR-0006): an existing deployment keeps its environment-driven look until an admin
 * changes something in the panel, and the deploy itself changes nothing.
 */
final readonly class CurrentAppearance
{
    public function __construct(
        private AppearanceRepository $appearances,
        private ThemeTokens $shipped,
        private Instance $instance,
    ) {}

    public function tokens(): ThemeTokens
    {
        return $this->appearances->load($this->instance->slug)?->tokens() ?? $this->shipped;
    }
}
