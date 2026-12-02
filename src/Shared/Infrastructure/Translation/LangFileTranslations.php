<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Credentia\Shared\Application\Translation\KeyFlattener;
use Credentia\Shared\Application\Translation\ShippedTranslations;
use Credentia\Shared\Domain\Translation\Locale;

/**
 * The lang files as the source of truth for which keys exist (ADR-0005).
 *
 * A file lang/nl/enrollment.php becomes the keys enrollment.*; nesting becomes
 * dots. Reading the files is the whole job, and it is the only place that knows
 * where they live.
 */
final readonly class LangFileTranslations implements ShippedTranslations
{
    public function __construct(
        private KeyFlattener $flattener,
        private string $path,
    ) {}

    public function forLocale(Locale $locale): array
    {
        $keys = [];

        foreach (glob($this->path.'/'.$locale->toString().'/*.php') ?: [] as $file) {
            /** @var array<array-key, mixed> $values */
            $values = require $file;

            $keys += $this->flattener->flatten($values, basename($file, '.php'));
        }

        return $keys;
    }

    public function all(): array
    {
        $all = [];

        foreach (Locale::SHIPPED as $locale) {
            $all[$locale] = $this->forLocale(Locale::fromString($locale));
        }

        return $all;
    }
}
