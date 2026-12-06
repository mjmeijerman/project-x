<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Instance;

use Vakproef\Shared\Domain\Exception\UnknownInstance;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * Which customer this deployment serves.
 *
 * One database, one admin and one theme per instance (ADR-0004), so the instance
 * is a property of the deployment, not of a row: it decides the brand name, the
 * default locale and which seeded theme an instance starts with.
 *
 * A name is an identity, not an entry in a list: any slug is an instance, so the
 * third customer is an environment file and never a pull request. What a repository
 * cannot make data is a name that is missing or malformed - that stops the boot,
 * because a deployment without its own name would serve somebody else's brand.
 */
final readonly class Instance
{
    /**
     * Lowercase letters, digits and single dashes between them. The name is used in a
     * URL and on the public disk under `brand/<name>/`, so anything else is refused
     * rather than sanitised into a second name for the same customer.
     */
    public const SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D';

    private function __construct(
        public string $slug,
        public string $brand,
        public string $locale,
    ) {}

    /**
     * The instance a deployment was configured with: its name, plus the brand and the
     * default locale that name does not carry (config/instance.php supplies those from
     * the environment).
     */
    public static function fromSlug(?string $configured, string $brand, string $locale): self
    {
        $slug = self::slug($configured);

        if (! in_array($locale, Locale::SHIPPED, true)) {
            throw UnknownInstance::locale($slug, $locale, Locale::SHIPPED);
        }

        return new self($slug, $brand, $locale);
    }

    /**
     * The configured name normalised, or a refusal that names what is wrong with it.
     */
    public static function slug(?string $configured): string
    {
        if ($configured === null || trim($configured) === '') {
            throw UnknownInstance::missing();
        }

        $slug = strtolower(trim($configured));

        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            throw UnknownInstance::malformed($configured);
        }

        return $slug;
    }

    /**
     * @return array{name: string, brand: string, locale: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->slug, 'brand' => $this->brand, 'locale' => $this->locale];
    }
}
