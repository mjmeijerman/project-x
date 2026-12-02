<?php

declare(strict_types=1);

namespace Database\Seeders;

use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Domain\Translation\TranslationKey;
use Credentia\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Illuminate\Database\Seeder;

/**
 * Seeds the demo data for the instance this deployment serves.
 *
 * The overrides come from config/instance.php, so a customer's wording is data: the
 * huisarts instance is seeded with its own labels, slingeland with its own, and the
 * demo with none. Nothing here creates a key; the writer refuses one that the lang
 * files do not ship.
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
