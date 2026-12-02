<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Credentia\Shared\Application\Translation\TranslationOverrides;
use Credentia\Shared\Application\Translation\TranslationResolver;
use Credentia\Shared\Domain\Translation\Locale;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Translation\Translator as BaseTranslator;

/**
 * One decorator, so every call site benefits from the override layer: __(),
 *
 * @lang, the Filament panel and the Blade shell all resolve through here.
 *
 * The order is ADR-0005's: override row, then the lang file, then the raw key. A
 * group key (a file that returns an array) is not overridable and passes through.
 */
final class TranslatorWithOverrides implements Translator
{
    public function __construct(
        // The concrete translator, not the contract: a package that registers its
        // own lang files calls addNamespace() on whatever is bound, and a decorator
        // has to pass that through instead of breaking the panel's boot.
        private readonly BaseTranslator $inner,
        private readonly TranslationOverrides $source,
        private readonly TranslationResolver $resolver,
    ) {}

    /**
     * @param  string  $key
     * @param  array<string, string|int|float>  $replace
     * @param  string|null  $locale
     * @return mixed
     */
    public function get($key, array $replace = [], $locale = null)
    {
        $shipped = $this->inner->get($key, $replace, $locale);

        if (! is_string($shipped)) {
            return $shipped;
        }

        $locale = is_string($locale) ? $locale : $this->getLocale();

        return $this->resolver->resolve(
            $this->overridesFor($locale)[$key] ?? null,
            $shipped === $key ? '' : $shipped,
            $key,
        );
    }

    /**
     * @param  string  $key
     * @param  \Countable|int|float|array<array-key, mixed>  $number
     * @param  array<string, string|int|float>  $replace
     * @param  string|null  $locale
     */
    public function choice($key, $number, array $replace = [], $locale = null): string
    {
        return $this->inner->choice($key, $number, $replace, $locale);
    }

    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }

    /**
     * @param  string  $locale
     */
    public function setLocale($locale): void
    {
        $this->inner->setLocale($locale);
    }

    /**
     * @param  string  $namespace
     * @param  string  $hint
     */
    public function addNamespace($namespace, $hint): void
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    /**
     * @param  string  $path
     */
    public function addPath($path): void
    {
        $this->inner->addPath($path);
    }

    /**
     * @param  string  $path
     */
    public function addJsonPath($path): void
    {
        $this->inner->addJsonPath($path);
    }

    /**
     * @return array<string, string>
     */
    private function overridesFor(string $locale): array
    {
        if (! in_array($locale, Locale::SHIPPED, true)) {
            return [];
        }

        // No memo here: the cache underneath DatabaseTranslationOverrides is what
        // keeps this cheap, and it is the cache the override writer bumps, so a
        // cleared override is visible on the very next call.
        return $this->source->forLocale(Locale::fromString($locale));
    }
}
