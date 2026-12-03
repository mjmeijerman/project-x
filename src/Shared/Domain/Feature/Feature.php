<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Feature;

/**
 * The things this instance can be configured to have, and nothing else.
 *
 * A feature is not a permission and not a tenant switch: it is one switch per instance,
 * stored as a row, turned by an admin. Keeping the set closed here - an enum and not a
 * free-text key - is what makes "off" a code path that exists: a page that is not in
 * this list cannot be switched off, and a page that is in it has a test that says so.
 *
 * The default is part of the definition, not of the row: a fresh instance has every
 * feature on, and the row only exists once somebody has turned one.
 */
enum Feature: string
{
    case Appearance = 'appearance';
    case Translations = 'translations';

    /**
     * The translation key an admin reads, in the locale of the panel.
     */
    public function label(): string
    {
        return 'panel.features.'.$this->value.'.label';
    }

    public function description(): string
    {
        return 'panel.features.'.$this->value.'.description';
    }

    /**
     * Whether a fresh instance has it: both are on, because turning a feature off is a
     * decision somebody takes, never something a deployment gets by default.
     */
    public function isEnabledByDefault(): bool
    {
        return true;
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }
}
