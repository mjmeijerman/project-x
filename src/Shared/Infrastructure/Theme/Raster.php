<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * The pixel operations both brand uploads need: contain, scale, colour, encode.
 *
 * Extracted so the logo and the favicon cannot drift apart. The rules an admin meets -
 * "contained, never stretched, never upscaled" and "the ratio is kept when it shrinks" -
 * live here once, because a second copy of "scale and re-encode" in a second class is how
 * one of them grows a bug the other does not have.
 *
 * No exception of its own: each caller has its own refusal (InvalidLogo, InvalidFavicon)
 * with its own limit and its own sentence, so these return null and the caller decides
 * what to tell the person who uploaded the file.
 */
final class Raster
{
    /**
     * The input ceiling both brand fields accept: 12 MB.
     *
     * One number, four places that have to agree - the two upload fields and the two
     * stores - so it is written once, here. `docker/php.ini` uploads 16 MB, Livewire's
     * own temporary-upload rule is the same 12 MB in kilobytes, and a field that is
     * stricter than either of those would refuse a phone photograph in the browser
     * before the server ever got the chance to shrink it.
     */
    public const MAX_UPLOAD_BYTES = 12582912;

    /** The same ceiling as a form asks for it: FileUpload::maxSize() counts kilobytes. */
    public const MAX_UPLOAD_KILOBYTES = 12288;

    /**
     * The ceiling for an SVG, which is a document and not a photograph.
     *
     * A vector mark is tens of kilobytes; anything past a megabyte is a raster someone
     * renamed, and rasterising it is what the other ceiling is for.
     */
    public const MAX_SVG_BYTES = 1048576;

    /**
     * One square: the brand colour behind, the image contained and centred.
     *
     * `contain` is the whole point - the scale is the smaller of the two fits, so the
     * image is never stretched to fill the square and never cropped to fake one. An
     * image narrower than it is tall gets brand-coloured bars either side, and an image
     * smaller than the square sits at its own size instead of being blown up.
     */
    public static function contain(\GdImage $source, int $size, int $background): ?\GdImage
    {
        // A square of at least one pixel: a zero-sized canvas is not an icon, and GD
        // answers false rather than an image.
        $side = max(1, $size);

        $canvas = imagecreatetruecolor($side, $side);

        if ($canvas === false) {
            return null;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, $background);

        $width = imagesx($source);
        $height = imagesy($source);

        // Never bigger than the source: the same "no upscale" rule the wide logo
        // renditions follow, applied to the axis that has room.
        $scale = min($side / max(1, $width), $side / max(1, $height), 1.0);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $source,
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
     * One rendition at a given height, width derived from the source's own ratio.
     *
     * The caller only asks for heights the image can fill (`HEIGHTS` is filtered against
     * it first), so this never upscales and never stretches: a 400x200 logo becomes 64x32
     * and a 4:1 mark stays 4:1 at every height. Here rather than in the logo store because
     * a second copy of "scale, keep the ratio, re-encode" is how the two brand images grow
     * the bug the other one does not have.
     */
    public static function scaleToHeight(\GdImage $source, int $height): ?\GdImage
    {
        $targetHeight = max(1, $height);
        $width = imagesx($source);
        $sourceHeight = max(1, imagesy($source));
        $targetWidth = max(1, (int) round($width * ($targetHeight / $sourceHeight)));

        $rendition = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($rendition === false) {
            return null;
        }

        imagealphablending($rendition, false);
        imagesavealpha($rendition, true);
        imagecopyresampled($rendition, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $sourceHeight);

        return $rendition;
    }

    /**
     * A #rrggbb brand colour as a GD colour, defaulting to the shipped primary so an
     * instance with no saved row still gets an icon that matches its own skin.
     */
    public static function colour(?string $colour): int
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

    /**
     * The bytes of one rendition, re-encoded from the decoded pixels.
     *
     * Re-encoding is what strips EXIF (the camera, the GPS position and the owner's name
     * never reach the public disk) and what refuses a file whose header lies about its
     * type. Null means "this extension cannot be encoded", and the caller refuses it.
     */
    public static function encode(\GdImage $image, string $extension): ?string
    {
        ob_start();

        $encoded = match ($extension) {
            'png' => imagepng($image),
            'jpg' => imagejpeg($image, null, 90),
            'webp' => imagewebp($image, null, 90),
            default => false,
        };

        $bytes = (string) ob_get_clean();

        return $encoded === false ? null : $bytes;
    }
}
