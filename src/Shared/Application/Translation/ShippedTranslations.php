<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Translation;

use Credentia\Shared\Domain\Translation\Locale;

/**
 * The keys the lang files ship, and their values.
 *
 * The files are the source of truth for which keys exist (ADR-0005): the admin
 * resource lists these, the sync command mirrors them, and a key that is not in
 * here cannot be overridden.
 */
interface ShippedTranslations
{
    /**
     * @return array<string, string>
     */
    public function forLocale(Locale $locale): array;

    /**
     * @return array<string, array<string, string>>
     */
    public function all(): array;
}
