<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;
use Throwable;

/**
 * The one place an uploaded logo becomes a URL.
 *
 * Only a file on the public disk, under brand/, of a shipped type and under 512 kB
 * is served, and it is served through the brand route rather than the disk's own URL:
 * the public disk is not linked into the web root, so `Storage::url()` hands out a path
 * that answers 403. That was a real defect - the admin uploaded a logo, the pages kept
 * showing the shipped one, and nothing said why.
 *
 * Every URL carries the version of the file it names. The route's path never changes when
 * a new upload writes new pixels under the same file names, so without a version the
 * browser keeps the bytes it already holds for the whole five minutes BrandLogoController
 * allows, and only a hard refresh shows the new mark - the operator's "logo na refresh".
 * Size and modification time are two stats and no read: cheap enough to spend on every
 * page, and different the moment the file is rewritten.
 */
final readonly class PublicLogo
{
    private const DIRECTORY = 'brand/';

    private const MAX_BYTES = 524288;

    /** A rendition name, and the only file names the serving route accepts. */
    private const RENDITION = '/^(?<kind>logo|icon)-(?<height>32|64|96|128|180)\.(?<extension>png|jpg|webp)$/';

    public function __construct(private FilesystemManager $filesystems) {}

    public function url(?string $path): ?string
    {
        $parts = $this->parts($path);

        if ($parts === null) {
            return null;
        }

        return $this->href($parts[0], $parts[1]);
    }

    /**
     * The URL of one rendition of the stored logo, or null when that height was never
     * written (a small logo is stored at its own height rather than upscaled).
     */
    public function rendition(?string $path, int $height): ?string
    {
        $parts = $this->parts($path);

        if ($parts === null) {
            return null;
        }

        $file = sprintf('logo-%d.%s', $height, pathinfo($parts[1], PATHINFO_EXTENSION));

        if (! $this->exists(self::DIRECTORY.$parts[0].'/'.$file)) {
            return null;
        }

        return $this->href($parts[0], $file);
    }

    /**
     * The URL of one square rendition - a tab icon, a touch icon, a mail header.
     *
     * A logo saved before square renditions existed has none, so this falls back to the
     * wide rendition of the same height: a tab icon is never a 404 and never blank, and
     * the next upload writes the square files.
     */
    public function icon(?string $path, int $size): ?string
    {
        $parts = $this->parts($path);

        if ($parts === null) {
            return null;
        }

        $file = sprintf('icon-%d.png', $size);

        return $this->exists(self::DIRECTORY.$parts[0].'/'.$file)
            ? $this->href($parts[0], $file)
            : $this->rendition($path, $size);
    }

    /**
     * One stored file as a URL, with the version of the bytes behind it.
     *
     * The version is of *this* file, not of the logo the admin uploaded: a rendition is
     * rewritten on its own when the picture changes, so each URL answers for the bytes the
     * browser would download from it.
     */
    private function href(string $instance, string $file): string
    {
        $version = $this->version(self::DIRECTORY.$instance.'/'.$file);

        return $version === null
            ? route('brand.logo', ['instance' => $instance, 'file' => $file])
            : route('brand.logo', ['instance' => $instance, 'file' => $file, 'v' => $version]);
    }

    /**
     * The identity of the stored bytes: their size and the moment they were written.
     *
     * Not the content: this runs for every brand URL on every page, and a hash would read
     * five files per render. A file of exactly the same size written within the same second
     * as its predecessor keeps the version, which is the one case this does not catch - and
     * a re-encoded rendition is not it, since its size follows its pixels.
     */
    private function version(string $path): ?string
    {
        $disk = $this->filesystems->disk('public');

        try {
            return sprintf('%d-%d', $disk->size($path), $disk->lastModified($path));
        } catch (Throwable) {
            // A file that vanished between the existence check and here is simply served
            // unversioned; a logo nobody can stat is not a reason to fail a page.
            return null;
        }
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function parts(?string $path): ?array
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY) || str_contains($path, '..')) {
            return null;
        }

        $relative = substr($path, strlen(self::DIRECTORY));
        $segments = explode('/', $relative);

        if (count($segments) !== 2) {
            return null;
        }

        [$instance, $file] = $segments;

        if (preg_match(self::RENDITION, $file) !== 1 || ! $this->exists($path)) {
            return null;
        }

        return [$instance, $file];
    }

    private function exists(string $path): bool
    {
        $disk = $this->filesystems->disk('public');

        return $disk->exists($path) && $disk->size($path) <= self::MAX_BYTES;
    }
}
