<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Instance;

use Credentia\Shared\Domain\Exception\UnknownInstance;
use Credentia\Shared\Domain\Translation\Locale;

/**
 * Which customer this deployment serves.
 *
 * One database, one admin and one theme per instance (ADR-0004), so the instance
 * is a property of the deployment, not of a row: it decides the brand name, the
 * default locale and which seeded theme an instance starts with. An unknown value
 * stops the boot instead of serving the wrong customer's brand.
 */
final readonly class Instance
{
    public const DEFAULT = 'demo';

    private function __construct(
        public string $slug,
        public string $brand,
        public string $locale,
    ) {}

    /**
     * @param  array<string, array{brand: string, locale: string}>  $known
     */
    public static function fromName(?string $name, array $known): self
    {
        $slug = $name === null ? self::DEFAULT : strtolower(trim($name));

        if ($slug === '') {
            $slug = self::DEFAULT;
        }

        if (! array_key_exists($slug, $known)) {
            throw UnknownInstance::named($slug, array_keys($known));
        }

        $brand = $known[$slug]['brand'];
        $locale = $known[$slug]['locale'];

        if (! in_array($locale, Locale::SHIPPED, true)) {
            throw UnknownInstance::locale($slug, $locale, Locale::SHIPPED);
        }

        return new self($slug, $brand, $locale);
    }

    /**
     * @return array{name: string, brand: string, locale: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->slug, 'brand' => $this->brand, 'locale' => $this->locale];
    }
}
