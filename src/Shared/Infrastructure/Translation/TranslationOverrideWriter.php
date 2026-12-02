<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Credentia\Shared\Application\Translation\ShippedTranslations;
use Credentia\Shared\Domain\Exception\InvalidTranslationKey;
use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Domain\Translation\TranslationKey;

/**
 * The only way an override is written.
 *
 * It refuses a key the lang files do not ship, which is the line ADR-0005 draws, and
 * an empty value clears the override instead of storing an empty string. Everything
 * that writes an override goes through here, the panel and the seeder alike.
 */
final readonly class TranslationOverrideWriter
{
    public function __construct(private ShippedTranslations $shipped) {}

    public function set(Locale $locale, TranslationKey $key, ?string $value): void
    {
        if (! array_key_exists($key->toString(), $this->shipped->forLocale($locale))) {
            throw InvalidTranslationKey::notShipped($key->toString());
        }

        $value = $value === null ? null : trim($value);

        TranslationRecord::query()->updateOrCreate(
            ['locale' => $locale->toString(), 'key' => $key->toString()],
            ['value' => $value === '' ? null : $value],
        );
    }
}
