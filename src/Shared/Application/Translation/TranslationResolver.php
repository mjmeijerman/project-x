<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Translation;

/**
 * The resolution order of ADR-0005, in one place: override row, then the shipped
 * lang file, then the raw key.
 *
 * A raw key on a page is a bug the tests catch, not a state to hide: falling back
 * to English would make a missing Dutch key invisible.
 */
final class TranslationResolver
{
    public function resolve(?string $override, string $shipped, string $rawKey): string
    {
        $override = $override === null ? '' : trim($override);

        if ($override !== '') {
            return $override;
        }

        if ($shipped !== '') {
            return $shipped;
        }

        return $rawKey;
    }
}
