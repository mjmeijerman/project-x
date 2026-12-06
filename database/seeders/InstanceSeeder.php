<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;

/**
 * Seeds the translation overrides for the instance this deployment serves.
 *
 * The overrides come from the deployment's environment (INSTANCE_TRANSLATION_OVERRIDES,
 * read by config/instance.php), so a customer's wording is data: a new customer seeds its
 * own labels without a line of code changing, and an instance that asks for none seeds
 * nothing. Nothing here creates a key; the writer refuses one that the lang files do not
 * ship (ADR-0005).
 */
final class InstanceSeeder extends Seeder
{
    public function run(TranslationOverrideWriter $writer): void
    {
        $locale = Locale::fromString((string) config('instance.locale'));

        /** @var array<string, string> $overrides */
        $overrides = config('instance.seeded_overrides', []);

        foreach ($overrides as $key => $value) {
            $writer->set($locale, TranslationKey::fromString($key), $value);
        }

        $this->command?->info(sprintf(
            'Seeded %d translation override(s) for instance "%s".',
            count($overrides),
            (string) config('instance.name'),
        ));
    }
}
