<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Console;

use Credentia\Shared\Application\Translation\ShippedTranslations;
use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Infrastructure\Translation\TranslationCache;
use Credentia\Shared\Infrastructure\Translation\TranslationRecord;
use Illuminate\Console\Command;

/**
 * Mirrors the shipped lang files into the translations table: one row per key per
 * locale, with a null value meaning "no override yet".
 *
 * Rows for keys the files no longer ship are deleted, which is what keeps the
 * admin unable to hold a key that does not exist in code.
 */
final class SyncTranslationsCommand extends Command
{
    protected $signature = 'credentia:translations:sync';

    protected $description = 'Mirror the shipped lang files into the translations table';

    public function handle(ShippedTranslations $shipped, TranslationCache $cache): int
    {
        foreach ($shipped->all() as $locale => $keys) {
            foreach (array_keys($keys) as $key) {
                TranslationRecord::query()->firstOrCreate(['locale' => $locale, 'key' => $key], ['value' => null]);
            }

            $removed = TranslationRecord::query()
                ->where('locale', $locale)
                ->whereNotIn('key', array_keys($keys))
                ->delete();

            $this->line(sprintf('%s: %d key(s), %d stale row(s) removed.', $locale, count($keys), $removed));
        }

        $cache->bump();

        $this->info('Translations synced.');

        return self::SUCCESS;
    }
}
