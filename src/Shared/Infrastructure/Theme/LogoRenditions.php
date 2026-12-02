<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Theme;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;

/**
 * Turns one upload into the fixed renditions the pages use, with GD.
 *
 * Three heights (32, 64, 128) and never an upscale: a tall logo is resized down,
 * a small one is stored as it is, and the ratio is preserved. Every rendition is
 * re-encoded from the decoded pixels, which is what strips EXIF (the camera, the
 * GPS position and the owner's name never reach the public disk) and what refuses
 * a file whose header lies about its type.
 *
 * No SVG is accepted anywhere: an SVG is a document that can carry script and
 * external references, and it would be served from the instance's own origin
 * (ADR-0004). Raster only, no new package — GD ships with PHP.
 */
final readonly class LogoRenditions
{
    /** The heights every page may ask for, smallest first. */
    public const HEIGHTS = [32, 64, 128];

    /** The per-instance directory on the public disk: one instance, one folder. */
    public const DIRECTORY = 'brand/';

    private const MAX_BYTES = 4194304;

    public function __construct(private FilesystemManager $filesystems) {}

    /**
     * Stores the renditions of an uploaded file and returns the path of the largest
     * one, which is the path the appearance row keeps. The upload itself is removed once
     * the renditions exist, on whichever private disk it was staged on.
     *
     * @throws InvalidLogo
     */
    public function store(string $upload, string $instance): string
    {
        // $upload is a path relative to the private disk the panel staged it on; the
        // public disk is only ever written with the renditions.
        $sourcePath = $this->filesystems->disk('local')->path($upload);
        $bytes = (int) @filesize($sourcePath);

        if ($bytes > self::MAX_BYTES) {
            throw InvalidLogo::tooLarge($bytes);
        }

        $image = $this->decode($sourcePath);
        $width = imagesx($image);
        $height = imagesy($image);
        $extension = $this->extension($sourcePath);
        $directory = self::DIRECTORY.$this->slug($instance);
        $disk = $this->filesystems->disk('public');
        $largest = '';

        // Never an upscale: only the heights this image can fill are written, and a
        // logo smaller than the smallest rendition is stored once, at its own height.
        $heights = array_values(array_filter(self::HEIGHTS, static fn (int $target): bool => $target <= $height));

        if ($heights === []) {
            $heights = [$height];
        }

        foreach ($heights as $target) {
            $rendition = $this->resize($image, $width, $height, $target);
            $path = sprintf('%s/logo-%d.%s', $directory, $target, $extension);

            $disk->put($path, $this->encode($rendition, $extension));

            $largest = $path;
        }

        // No imagedestroy(): it is deprecated in PHP 8.5 and has done nothing since 8.0.
        // The upload was only a carrier for the pixels: the renditions are the logo, and
        // leaving the original behind would publish an image with its EXIF intact.
        $this->filesystems->disk('local')->delete($upload);

        return $largest;
    }

    /**
     * Removes every rendition of this instance; the delete action calls this before
     * the appearance row forgets the logo, so the shipped logo comes back.
     */
    public function forget(string $instance): void
    {
        $this->filesystems->disk('public')->deleteDirectory(self::DIRECTORY.$this->slug($instance));
    }

    private function decode(string $sourcePath): \GdImage
    {
        $contents = (string) @file_get_contents($sourcePath);

        // getimagesize() reads the header and returns false for anything that is not
        // a raster image it knows: an SVG, a text file, a zip bomb's cousin.
        if (@getimagesize($sourcePath) === false) {
            throw InvalidLogo::unsupportedType();
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw InvalidLogo::unreadable();
        }

        return $image;
    }

    private function extension(string $sourcePath): string
    {
        /** @var array{2?: int}|false $info */
        $info = @getimagesize($sourcePath);

        return match ($info[2] ?? 0) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => throw InvalidLogo::unsupportedType(),
        };
    }

    private function resize(\GdImage $source, int $width, int $height, int $target): \GdImage
    {
        // The caller only asks for heights this image can fill, so the target *is* the
        // height: a 400x200 logo becomes 64x32 without ever being stretched.
        $scaledHeight = max(1, $target);
        $scaledWidth = max(1, (int) round($width * ($scaledHeight / max(1, $height))));

        $rendition = imagecreatetruecolor($scaledWidth, $scaledHeight);

        if ($rendition === false) {
            throw InvalidLogo::unreadable();
        }

        imagealphablending($rendition, false);
        imagesavealpha($rendition, true);
        imagecopyresampled($rendition, $source, 0, 0, 0, 0, $scaledWidth, $scaledHeight, $width, $height);

        return $rendition;
    }

    private function encode(\GdImage $image, string $extension): string
    {
        ob_start();

        match ($extension) {
            'png' => imagepng($image),
            'jpg' => imagejpeg($image, null, 90),
            'webp' => imagewebp($image, null, 90),
            default => throw InvalidLogo::unsupportedType(),
        };

        return (string) ob_get_clean();
    }

    private function slug(string $instance): string
    {
        return preg_replace('/[^a-z0-9_-]/', '-', strtolower($instance)) ?? 'instance';
    }
}
