<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Illuminate\Contracts\Cache\Repository;

/**
 * The override cache, per locale, with one version counter as the bust.
 *
 * Saving an override bumps the version, which changes every cache key at once:
 * no per-locale bookkeeping to forget. The counter lives in the cache store, so
 * the same store has to be reachable by every app container.
 */
final readonly class TranslationCache
{
    private const VERSION_KEY = 'credentia:translations:version';

    public function __construct(private Repository $cache) {}

    /**
     * @param  \Closure(): array<string, string>  $load
     * @return array<string, string>
     */
    public function remember(string $locale, \Closure $load): array
    {
        /** @var array<string, string> $overrides */
        $overrides = $this->cache->rememberForever($this->key($locale), $load);

        return $overrides;
    }

    public function bump(): void
    {
        $this->cache->forever(self::VERSION_KEY, $this->version() + 1);
    }

    public function version(): int
    {
        return (int) $this->cache->get(self::VERSION_KEY, 1);
    }

    private function key(string $locale): string
    {
        return sprintf('credentia:translations:%d:%s', $this->version(), $locale);
    }
}
