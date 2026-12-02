<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Translation;

use Credentia\Shared\Domain\Translation\Locale;

/**
 * The override rows of this instance, per locale, keyed by translation key.
 *
 * A port: the translator decorator does not care whether the rows come from a
 * table, a cache or a test double, and the cache is an implementation detail of
 * the adapter (busted when an override is saved).
 */
interface TranslationOverrides
{
    /**
     * @return array<string, string>
     */
    public function forLocale(Locale $locale): array;
}
