<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Credentia\Shared\Application\Translation\ShippedTranslations;

/**
 * Makes the translations table show every shipped key, with no sync step in between.
 *
 * ADR-0005 says the lang files decide which keys exist; the table only holds the value
 * an admin changed. So the rows are not content, they are the editable form of the
 * files: a key that postdates the last `credentia:translations:sync` must still appear
 * on the page, and an admin who opens the page right after a deploy should not have to
 * be told about a command first.
 *
 * Idempotent by design: it only inserts a row for a key that is not there yet, and it
 * never touches a value. Keys the files no longer ship are *not* removed here (that is
 * the sync command's job, at deploy time, when nobody is looking at the page).
 */
final readonly class TranslationIndex
{
    public function __construct(private ShippedTranslations $shipped) {}

    public function ensure(): void
    {
        foreach ($this->shipped->all() as $locale => $keys) {
            $existing = TranslationRecord::query()
                ->where('locale', $locale)
                ->pluck('key')
                ->all();

            $missing = array_values(array_diff(array_keys($keys), $existing));

            // One insert per page load instead of one per key: a deploy can add dozens.
            foreach (array_chunk($missing, 100) as $chunk) {
                TranslationRecord::query()->insert(array_map(
                    static fn (string $key): array => ['locale' => $locale, 'key' => $key, 'value' => null],
                    $chunk,
                ));
            }
        }
    }
}
