<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Content;

use Vakproef\Catalog\Domain\Exception\EmptyTranslation;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * One piece of course text and the value it has per locale.
 *
 * A value that is present is never blank: "" is not a translation, it is a field
 * somebody forgot to fill in, and a course that renders an empty body is worse than one
 * that refuses to be published. A locale that is absent is a gap the completeness rule
 * can name, which is what makes "no half-translated course" a check instead of a hope.
 */
final readonly class TranslatedText
{
    /**
     * @param  array<string, string>  $values
     */
    private function __construct(private array $values) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param  array<string, string>  $values  locale => value
     */
    public static function of(array $values): self
    {
        $normalised = [];

        foreach ($values as $locale => $value) {
            $normalised[Locale::fromString((string) $locale)->toString()] = self::clean((string) $locale, $value);
        }

        return new self($normalised);
    }

    /**
     * The value in one locale, or null when nobody wrote it yet.
     */
    public function in(string $locale): ?string
    {
        return $this->values[$locale] ?? null;
    }

    /**
     * The value in the visitor's locale, or the fallback's when this field is genuinely
     * untranslated. Dutch is the fallback because it is the language the course is
     * written in first.
     *
     * @param  list<string>  $fallbacks
     */
    public function inOrFallback(string $locale, array $fallbacks = ['nl']): ?string
    {
        foreach ([$locale, ...$fallbacks] as $candidate) {
            if (isset($this->values[$candidate])) {
                return $this->values[$candidate];
            }
        }

        return null;
    }

    public function with(string $locale, string $value): self
    {
        $values = $this->values;
        $values[Locale::fromString($locale)->toString()] = self::clean($locale, $value);

        return new self($values);
    }

    /**
     * @param  list<string>|null  $locales
     */
    public function isComplete(?array $locales = null): bool
    {
        return $this->missing($locales) === [];
    }

    /**
     * @param  list<string>|null  $locales
     * @return list<string>
     */
    public function missing(?array $locales = null): array
    {
        $missing = [];

        foreach ($locales ?? Locale::SHIPPED as $locale) {
            if (! isset($this->values[$locale]) || trim($this->values[$locale]) === '') {
                $missing[] = $locale;
            }
        }

        return $missing;
    }

    /**
     * @return array<string, string>
     */
    public function values(): array
    {
        return $this->values;
    }

    private static function clean(string $locale, string $value): string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            throw EmptyTranslation::forLocale($locale);
        }

        return $trimmed;
    }
}
