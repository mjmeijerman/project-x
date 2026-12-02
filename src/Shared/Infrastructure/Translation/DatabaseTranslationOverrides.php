<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Credentia\Shared\Application\Translation\TranslationOverrides;
use Credentia\Shared\Domain\Translation\Locale;
use Throwable;

/**
 * The override rows of this instance, read once per locale per cache version.
 *
 * A row with an empty value is not an override: clearing the field in the admin
 * is how an override is removed, and the shipped value has to come back.
 */
final readonly class DatabaseTranslationOverrides implements TranslationOverrides
{
    public function __construct(private TranslationCache $cache) {}

    public function forLocale(Locale $locale): array
    {
        try {
            return $this->cache->remember($locale->toString(), fn (): array => $this->load($locale));
        } catch (Throwable) {
            // An override is a nicety, the shipped value is the contract: a schema
            // that cannot be read must not turn every page into a 500. Nothing is
            // cached here, so overrides come back as soon as the schema answers.
            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    private function load(Locale $locale): array
    {
        $overrides = [];

        /** @var TranslationRecord $record */
        foreach (TranslationRecord::query()->where('locale', $locale->toString())->get() as $record) {
            $value = trim((string) $record->value);

            if ($value !== '') {
                $overrides[$record->key] = $value;
            }
        }

        return $overrides;
    }
}
