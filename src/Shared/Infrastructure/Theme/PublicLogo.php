<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Theme;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;

/**
 * The one place an uploaded logo becomes a URL.
 *
 * Only a file on the public disk, under brand/, of a shipped type and under 512 kB
 * is served. Everything else renders no logo at all: a broken image is better than
 * a file from outside the disk, which is how an upload becomes a file read.
 */
final readonly class PublicLogo
{
    private const DIRECTORY = 'brand/';

    private const MAX_BYTES = 524288;

    public function __construct(private FilesystemManager $filesystems) {}

    public function url(?string $path): ?string
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY) || str_contains($path, '..')) {
            return null;
        }

        $disk = $this->filesystems->disk('public');

        if (! $disk->exists($path) || $disk->size($path) > self::MAX_BYTES) {
            return null;
        }

        return $disk->url($path);
    }
}
