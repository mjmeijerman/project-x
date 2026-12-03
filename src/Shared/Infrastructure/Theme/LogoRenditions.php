<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;

/**
 * Turns one upload into the fixed renditions the pages use, with GD.
 *
 * Five heights (32, 64, 96, 128, 180) and never an upscale: a tall logo is resized down,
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
    public const HEIGHTS = [32, 64, 96, 128, 180];

    /**
     * The square renditions: a tab icon, a touch icon, a mail header.
     *
     * Square is not a choice: a browser that is handed a 4:1 file for `rel="icon"`
     * squeezes it, and a wordmark comes out as a smear. These are *contained*, never
     * stretched - the logo keeps its own ratio inside a square of the brand colour.
     */
    public const ICON_SIZES = [32, 96, 180];

    /**
     * The rendition the pages show. 128 covers a 48-64px logo on a retina screen, and
     * 180 exists for the touch icon rather than for the page, so a page logo that is
     * four times the display size would be wasted bytes on every request.
     */
    public const DISPLAY_HEIGHT = 128;

    /**
     * The shape the logo is stored in, and what the admin's cropper starts from.
     *
     * A logo sits in a header next to a name, so it is wide; 4:1 leaves room for a
     * wordmark without forcing one. An upload that is not cropped in the browser is
     * centre-cropped to this ratio here, which is the no-javascript path: the same
     * shape, chosen with the mouse or chosen by the server.
     */
    public const CROP_RATIO = 4;

    /** The per-instance directory on the public disk: one instance, one folder. */
    public const DIRECTORY = 'brand/';

    private const MAX_BYTES = 4194304;

    public function __construct(private FilesystemManager $filesystems) {}

    /**
     * Stores the renditions of an uploaded file and returns the path the appearance row
     * keeps: the display rendition when the image is tall enough for it, the largest one
     * written otherwise. The upload itself is removed once the renditions exist, on
     * whichever private disk it was staged on.
     *
     * @throws InvalidLogo
     */
    public function store(string $upload, string $instance, ?string $background = null): string
    {
        // $upload is a path relative to the private disk the panel staged it on; the
        // public disk is only ever written with the renditions.
        $sourcePath = $this->filesystems->disk('local')->path($upload);
        $bytes = (int) @filesize($sourcePath);

        if ($bytes > self::MAX_BYTES) {
            throw InvalidLogo::tooLarge($bytes);
        }

        $image = $this->decode($sourcePath);

        // Always the same shape, whether the browser cropped it or not: an image that
        // already is 4:1 passes through untouched, so the two paths agree instead of
        // producing two different logos.
        $image = $this->centreCrop($image);

        $width = imagesx($image);
        $height = imagesy($image);
        $extension = $this->extension($sourcePath);
        $directory = self::DIRECTORY.$this->slug($instance);
        $disk = $this->filesystems->disk('public');
        $display = '';
        $largest = '';
        $brand = $this->colour($background);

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

            if ($target === self::DISPLAY_HEIGHT) {
                $display = $path;
            }
        }

        // The square renditions, written after the wide ones and always as PNG: a tab
        // icon and a touch icon are squares of the brand colour with the logo inside at
        // its own ratio. Each is written at the size it will be served at, so the
        // browser never has to guess and the favicon is never a squeezed wordmark.
        foreach (self::ICON_SIZES as $size) {
            $disk->put(
                sprintf('%s/icon-%d.png', $directory, $size),
                $this->encode($this->icon($image, $width, $height, $size, $brand), 'png'),
            );
        }

        // No imagedestroy(): it is deprecated in PHP 8.5 and has done nothing since 8.0.
        // The upload was only a carrier for the pixels: the renditions are the logo, and
        // leaving the original behind would publish an image with its EXIF intact.
        $this->filesystems->disk('local')->delete($upload);

        return $display !== '' ? $display : $largest;
    }

    /**
     * Removes every rendition of this instance; the delete action calls this before
     * the appearance row forgets the logo, so the shipped logo comes back.
     */
    public function forget(string $instance): void
    {
        $this->filesystems->disk('public')->deleteDirectory(self::DIRECTORY.$this->slug($instance));
    }

    /**
     * Cuts the middle out at CROP_RATIO, without resampling: the renditions do the
     * scaling, and cropping first is what keeps a 4:1 shape at every height.
     */
    private function centreCrop(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $targetWidth = min($width, (int) round($height * self::CROP_RATIO));
        $targetHeight = min($height, (int) round($targetWidth / self::CROP_RATIO));

        if ($targetWidth === $width && $targetHeight === $height) {
            return $image;
        }

        if ($targetWidth < 1 || $targetHeight < 1) {
            throw InvalidLogo::unreadable();
        }

        $cropped = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($cropped === false) {
            throw InvalidLogo::unreadable();
        }

        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        imagecopy(
            $cropped,
            $image,
            0,
            0,
            (int) round(($width - $targetWidth) / 2),
            (int) round(($height - $targetHeight) / 2),
            $targetWidth,
            $targetHeight,
        );

        return $cropped;
    }

    /**
     * One square rendition: the brand colour behind, the logo contained and centred.
     *
     * `contain` is the whole point - the scale is the smaller of the two fits, so the
     * logo is never stretched to fill the square and never cropped to fake one. A logo
     * narrower than it is tall gets brand-coloured bars either side, which is what the
     * brand colour is for.
     */
    private function icon(\GdImage $logo, int $width, int $height, int $size, int $background): \GdImage
    {
        // A square of at least one pixel: a zero-sized canvas is not an icon, and GD
        // answers false rather than an image.
        $side = max(1, $size);

        $canvas = imagecreatetruecolor($side, $side);

        if ($canvas === false) {
            throw InvalidLogo::unreadable();
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, $background);

        // A logo smaller than the square is not upscaled: it sits at its own size in the
        // middle, which is the same "never bigger than it is" rule the wide renditions
        // follow.
        $scale = min($side / max(1, $width), $side / max(1, $height), 1.0);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $logo,
            (int) round(($side - $targetWidth) / 2),
            (int) round(($side - $targetHeight) / 2),
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        return $canvas;
    }

    /**
     * A #rrggbb brand colour as a GD colour, defaulting to the shipped primary so an
     * instance with no saved row still gets an icon that matches its own skin.
     */
    private function colour(?string $colour): int
    {
        $value = is_string($colour) && preg_match('/^#[0-9a-f]{6}$/', strtolower($colour)) === 1
            ? strtolower($colour)
            : strtolower((string) config('theme.primary'));

        // A GD colour is a packed integer, not an allocation: the same value works on
        // every image, which is why no temporary canvas is needed to make one.
        return ((int) hexdec(substr($value, 1, 2)) << 16)
            | ((int) hexdec(substr($value, 3, 2)) << 8)
            | (int) hexdec(substr($value, 5, 2));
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
